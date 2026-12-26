<?php

namespace Tests\Feature;

use App\Models\PrintJob;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfficeReportAndPagesTest extends TestCase
{
    use RefreshDatabase;

    private function office(bool $isOffice = true): Shop
    {
        $user = User::factory()->create(['role' => 'shop_owner']);

        return Shop::create([
            'user_id' => $user->id, 'name' => 'Demo', 'slug' => 'demo-' . Str::random(5), 'phone' => '01700000000',
            'is_office_mode' => $isOffice, 'has_nid_print' => true, 'api_token' => Str::random(40), 'is_active' => true,
            'subscription_plan' => 'office_trial', 'subscription_expires_at' => now()->addDays(7),
        ])->refresh();
    }

    private function job(Shop $shop, array $data = []): PrintJob
    {
        return PrintJob::create($data + [
            'shop_id' => $shop->id, 'customer_name' => 'Rafiq', 'file_name' => 'a.pdf', 'original_name' => 'a.pdf', 'file_path' => 'x/a.pdf',
            'file_type' => 'pdf', 'total_pages' => 1, 'copies' => 1, 'color_mode' => 'bw', 'total_amount' => 0,
            'payment_method' => 'cash', 'payment_status' => 'paid', 'print_status' => 'printed',
        ]);
    }

    public function test_office_report_counts_only_finished_prints_and_real_sheets(): void
    {
        $shop = $this->office();
        $this->job($shop, ['total_pages' => 5, 'copies' => 2, 'is_duplex' => true]); // 3 sheets x 2
        $this->job($shop, ['total_pages' => 4, 'color_mode' => 'color']);
        $this->job($shop, ['color_mode' => 'photocopy']);
        $this->job($shop, ['total_pages' => 50, 'print_status' => 'queued']);
        $this->job($shop, ['total_pages' => 50, 'print_status' => 'failed', 'color_mode' => 'color']);
        $this->job($shop, ['total_pages' => 50, 'print_status' => 'cancelled']);

        $response = $this->actingAs($shop->user)->get(route('shop.reports'))->assertOk()->assertSee('প্রিন্ট ব্যর্থ');
        $metrics = $response->viewData('metrics');
        $this->assertSame(11, $metrics['total_pages_printed']);
        $this->assertSame([1, 1, 1], [$metrics['bw_jobs'], $metrics['color_jobs'], $metrics['photocopy_jobs']]);
        $this->assertSame([3, 1, 1], [$metrics['printed_jobs'], $metrics['cancelled_jobs'], $metrics['failed_jobs']]);

        $print = $this->get(route('shop.reports.print'))->assertOk();
        $this->assertSame(11, $print->viewData('metrics')['total_pages_printed']);

        $csv = $this->get(route('shop.reports.export'))->streamedContent();
        $this->assertStringContainsString('প্রিন্ট ব্যর্থ', $csv);
        $this->assertStringContainsString(',5,2,6,', $csv);
    }

    public function test_shop_report_still_counts_pages(): void
    {
        $shop = $this->office(false);
        $this->job($shop, ['total_pages' => 5, 'copies' => 2, 'is_duplex' => true]);

        $metrics = $this->actingAs($shop->user)->get(route('shop.reports'))->assertOk()->viewData('metrics');
        $this->assertSame(10, $metrics['total_pages_printed']);
    }

    public function test_office_prints_need_an_employee_name(): void
    {
        $shop = $this->office();
        $file = fn () => UploadedFile::fake()->create('memo.pdf', 50, 'application/pdf');

        foreach ([null, '   '] as $name) {
            $this->post(route('customer.office_submit', $shop->slug), ['document' => $file(), 'color_mode' => 'bw', 'copies' => 1, 'employee_name' => $name])
                ->assertSessionHasErrors('employee_name');
        }
        $this->post(route('customer.office_nid_submit', $shop->slug), ['color_mode' => 'bw', 'copies' => 1])->assertSessionHasErrors('employee_name');
        $this->assertDatabaseCount('print_jobs', 0);

        $this->get(route('customer.office_upload', $shop->slug))->assertOk()->assertSee('name="employee_name" required', false);
        $this->get(route('customer.office_nid_upload', $shop->slug))->assertOk()->assertSee('name="employee_name" required', false);
    }

    public function test_home_login_and_office_pages_speak_to_offices(): void
    {
        $this->get('/')->assertOk()->assertSee(route('office'), false);
        $this->get('/office')->assertOk()->assertSee('৳ ৪৯৯')->assertSee('type=office', false);
        $this->get('/login')->assertOk()->assertDontSee('দোকানদার')->assertSee('type=office', false)->assertSee('type=shop', false);
        $this->get('/sitemap.xml')->assertSee('/office<', false);
    }
}
