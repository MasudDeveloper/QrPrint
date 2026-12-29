<?php

namespace Tests\Feature;

use App\Mail\SubscriptionExpiring;
use App\Models\PrintJob;
use App\Models\Setting;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExpiryReminderAndStaffTotalsTest extends TestCase
{
    use RefreshDatabase;

    private function shop(array $data = [], int $ageDays = 30): Shop
    {
        $shop = Shop::create($data + [
            'user_id' => User::factory()->create(['role' => 'shop_owner'])->id, 'name' => 'Demo', 'slug' => 'demo-' . Str::random(6),
            'phone' => '01700000000', 'is_office_mode' => true, 'has_nid_print' => true, 'api_token' => Str::random(40), 'is_active' => true,
            'subscription_plan' => 'office_monthly', 'subscription_expires_at' => now()->addDays(20),
        ]);
        $shop->forceFill(['created_at' => now()->subDays($ageDays)])->save();

        return $shop->refresh();
    }

    private function job(Shop $shop, string $name, array $data = []): void
    {
        PrintJob::create($data + [
            'shop_id' => $shop->id, 'customer_name' => $name, 'file_name' => 'a.pdf', 'original_name' => 'a.pdf', 'file_path' => 'x/a.pdf',
            'file_type' => 'pdf', 'total_pages' => 1, 'copies' => 1, 'color_mode' => 'bw', 'total_amount' => 0,
            'payment_method' => 'cash', 'payment_status' => 'paid', 'print_status' => 'printed',
        ]);
    }

    public function test_each_reminder_is_sent_once_and_starts_afresh_after_renewal(): void
    {
        Mail::fake();
        $shop = $this->shop(['subscription_expires_at' => now()->addDays(4)]);
        $run = fn () => $this->artisan('subscriptions:remind')->assertSuccessful();

        $run();
        Mail::assertNothingSent();

        $this->travel(25)->hours(); // 71 hours left
        $run();
        $run();
        Mail::assertSent(SubscriptionExpiring::class, 1);
        Mail::assertSent(SubscriptionExpiring::class, fn ($mail) => $mail->hasTo($shop->user->email));

        $this->travel(48)->hours(); // 23 hours left
        $run();
        $run();
        Mail::assertSent(SubscriptionExpiring::class, 2);

        $shop->refresh()->update(['subscription_expires_at' => now()->addDays(2)]);
        $run();
        Mail::assertSent(SubscriptionExpiring::class, 3);

        $this->travel(3)->days(); // Expired
        $run();
        Mail::assertSent(SubscriptionExpiring::class, 3);
    }

    public function test_shops_that_need_no_reminder_get_none(): void
    {
        Mail::fake();
        $this->shop(['subscription_expires_at' => now()->addDay(), 'is_lifetime' => true]);
        $this->shop(['subscription_expires_at' => now()->addDay(), 'is_active' => false]);
        $this->shop(['subscription_expires_at' => now()->addDays(10)]);
        $this->shop(['subscription_expires_at' => now()->subHour()]);
        $this->shop(['subscription_expires_at' => now()->addHours(24), 'subscription_plan' => 'free_trial'], 0);

        $this->artisan('subscriptions:remind')->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_a_failed_or_unconfigured_mail_is_tried_again_later(): void
    {
        $shop = $this->shop(['subscription_expires_at' => now()->addDays(2)]);

        config(['mail.default' => 'log']);
        $this->artisan('subscriptions:remind')->assertSuccessful();
        $this->assertNull($shop->refresh()->expiry_reminder_sent);

        config(['mail.default' => 'array']);
        Mail::shouldReceive('to->send')->once()->andThrow(new \RuntimeException('SMTP down'));
        $this->artisan('subscriptions:remind')->assertSuccessful();
        $this->assertNull($shop->refresh()->expiry_reminder_sent);
    }

    public function test_reminder_text_fits_the_kind_of_customer(): void
    {
        $office = new SubscriptionExpiring($this->shop(['subscription_expires_at' => now()->addDays(2)]));
        $office->assertSeeInHtml('কর্মীরা');
        $office->assertSeeInHtml(route('shop.subscription'), false);
        (new SubscriptionExpiring($this->shop(['is_office_mode' => false, 'subscription_expires_at' => now()->addDays(2)])))->assertSeeInHtml('কাস্টমাররা');
    }

    public function test_office_report_totals_paper_per_employee(): void
    {
        $shop = $this->shop();
        $this->job($shop, 'Rafiq', ['total_pages' => 5, 'copies' => 2, 'is_duplex' => true]);
        $this->job($shop, ' rafiq ', ['total_pages' => 4, 'color_mode' => 'color']);
        $this->job($shop, "জ\u{09DF}", ['total_pages' => 20]);
        $this->job($shop, "জ\u{09AF}\u{09BC}", ['total_pages' => 1]);
        $this->job($shop, 'Rafiq', ['total_pages' => 99, 'print_status' => 'failed']);
        $this->job($shop, '=HACK()');
        $this->job($this->shop(), 'Other office', ['total_pages' => 70]);

        $response = $this->actingAs($shop->user)->get(route('shop.reports', ['period' => 'this_month']))->assertOk()->assertSee('কর্মী ধরে মোট কাগজ');
        $totals = $response->viewData('employees');
        $this->assertSame([21, 10, 1], $totals->pluck('sheets')->all());
        $this->assertSame([0, 4, 0], $totals->pluck('color_sheets')->all());
        $this->assertSame([2, 2, 1], $totals->pluck('prints')->all());
        $this->assertSame($response->viewData('metrics')['total_pages_printed'], $totals->sum('sheets'));

        $this->get(route('shop.reports.print', ['period' => 'this_month']))->assertOk()->assertSee('কর্মী ধরে মোট কাগজ');
        $csv = $this->get(route('shop.reports.export', ['period' => 'this_month', 'summary' => 'employees']))->assertOk()->streamedContent();
        $this->assertStringContainsString(',2,4,10', $csv);
        $this->assertStringContainsString("'=HACK()", $csv);
        $this->assertStringNotContainsString('Other office', $csv);
    }

    public function test_shop_report_has_no_employee_totals(): void
    {
        $shop = $this->shop(['is_office_mode' => false]);
        $this->job($shop, 'Customer');
        $this->actingAs($shop->user)->get(route('shop.reports'))->assertOk()->assertDontSee('কর্মী ধরে মোট কাগজ');
        $this->get(route('shop.reports.print'))->assertOk()->assertDontSee('কর্মী ধরে মোট কাগজ');
    }

    public function test_home_demo_button_always_leads_somewhere(): void
    {
        $this->get('/')->assertOk()->assertDontSee('#video-demo', false)->assertSee('ফ্রি চালিয়ে দেখুন');
        Setting::set('homepage_video_url', 'https://youtu.be/dQw4w9WgXcQ');
        $this->get('/')->assertOk()->assertSee('href="#video-demo"', false)->assertSee('id="video-demo"', false);
    }

    public function test_staff_forms_remember_the_name_on_the_device(): void
    {
        $shop = $this->shop();
        foreach (['customer.office_upload', 'customer.office_nid_upload'] as $page) {
            $this->get(route($page, $shop->slug))->assertOk()->assertSee('ps_employee_' . $shop->id, false);
        }
    }
}
