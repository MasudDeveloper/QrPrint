<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Setting;
use App\Models\Shop;
use App\Models\ShopSubscription;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PdfPageCounter;
use App\Services\SystemCrashLogger;
use App\Support\PageRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function shop(array $attributes = []): Shop
    {
        return Shop::create($attributes + [
            'user_id' => User::factory()->create(['role' => 'shop_owner'])->id,
            'name' => 'Test Shop',
            'phone' => '01711111111',
            'rate_bw_single' => 3,
            'rate_bw_double' => 5,
            'rate_photo_passport' => 30,
            'has_bw_print' => true,
            'has_passport_photo' => true,
            'has_nid_print' => true,
            'is_active' => true,
            'is_lifetime' => true,
        ])->refresh();
    }

    private function job(Shop $shop, array $attributes = []): PrintJob
    {
        $token = 'PS-' . strtoupper(\Illuminate\Support\Str::random(8));
        Storage::disk('local')->put("print_uploads/{$token}.pdf", 'file');

        return PrintJob::create($attributes + [
            'shop_id' => $shop->id,
            'job_token' => $token,
            'customer_name' => 'Customer',
            'file_name' => "{$token}.pdf",
            'original_name' => 'doc.pdf',
            'file_path' => "print_uploads/{$token}.pdf",
            'file_type' => 'pdf',
            'total_pages' => 1,
            'copies' => 1,
            'color_mode' => 'bw',
            'total_amount' => 10,
            'payment_method' => 'bkash',
            'payment_status' => 'pending',
            'print_status' => 'queued',
        ]);
    }

    /** A real PDF, optionally with its page tree in a compressed object stream. */
    private function pdf(int $pages, bool $compressed = false, ?int $declaredCount = null): string
    {
        $kids = implode(' ', array_map(fn ($i) => ($i + 3) . ' 0 R', range(0, $pages - 1)));
        $objects = [
            1 => '<</Type/Catalog/Pages 2 0 R>>',
            2 => "<</Type/Pages/Kids[{$kids}]/Count " . ($declaredCount ?? $pages) . '>>',
        ];
        for ($i = 0; $i < $pages; $i++) {
            $objects[$i + 3] = '<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]>>';
        }

        if (!$compressed) {
            $body = '';
            foreach ($objects as $number => $object) {
                $body .= "{$number} 0 obj\n{$object}\nendobj\n";
            }

            return "%PDF-1.4\n{$body}trailer\n<</Root 1 0 R>>\n%%EOF";
        }

        $index = $data = '';
        foreach ($objects as $number => $object) {
            $index .= $number . ' ' . strlen($data) . ' ';
            $data .= $object . ' ';
        }
        $stream = gzcompress($index . $data);

        return "%PDF-1.5\n900 0 obj\n<</Type/ObjStm/N " . count($objects) . '/First ' . strlen($index)
            . '/Filter/FlateDecode/Length ' . strlen($stream) . ">>\nstream\n{$stream}\nendstream\nendobj\n"
            . "901 0 obj\n<</Type/XRef/Root 1 0 R/Length 0>>\nstream\n\nendstream\nendobj\n%%EOF";
    }

    private function order(Shop $shop, array $data, ?UploadedFile $file = null)
    {
        return $this->post(route('customer.submit', $shop->slug), $data + [
            'document' => $file ?? UploadedFile::fake()->createWithContent('a.pdf', $this->pdf(10)),
            'color_mode' => 'bw',
            'copies' => 1,
            'total_pages' => 1,
            'payment_method' => 'cash',
        ]);
    }

    // ---- Access -------------------------------------------------------------

    public function test_shop_owner_cannot_enter_any_admin_page(): void
    {
        $shop = $this->shop();
        $this->actingAs($shop->user);

        foreach (['dashboard', 'settings', 'shops', 'subscriptions', 'jobs', 'logs', 'messages', 'live_status'] as $page) {
            $this->get(route("admin.{$page}"))->assertForbidden();
        }
        $this->post(route('admin.settings.update'), ['admin_bkash_number' => '01999999999'])->assertForbidden();
        $this->post(route('admin.shops.plan', $shop), ['action_type' => 'make_lifetime'])->assertForbidden();
        $this->post(route('admin.shops.login_as', $shop))->assertForbidden();
    }

    public function test_super_admin_can_open_every_admin_page(): void
    {
        $this->shop();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));

        foreach (['dashboard', 'settings', 'shops', 'subscriptions', 'jobs', 'logs', 'messages', 'live_status'] as $page) {
            $this->get(route("admin.{$page}"))->assertOk();
        }
    }

    public function test_admin_can_enter_a_shop_by_post_only_and_return(): void
    {
        $shop = $this->shop();
        $admin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($admin)->get("/admin/shops/{$shop->id}/login")->assertStatus(405);
        $this->post(route('admin.shops.login_as', $shop))->assertRedirect(route('shop.dashboard'));
        $this->assertAuthenticatedAs($shop->user);
        $this->get(route('admin.revert_impersonation'))->assertRedirect(route('admin.shops'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_suspended_user_cannot_log_in_and_live_session_ends(): void
    {
        $user = $this->shop()->user;
        $user->update(['status' => 'suspended']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($user)->get(route('shop.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_password_reset_does_not_reveal_accounts_or_log_in(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->post(route('password.email'), ['email' => $user->email]);
        $unknown = $this->post(route('password.email'), ['email' => 'nobody@example.com']);
        $known->assertSessionHasNoErrors();
        $unknown->assertSessionHasNoErrors();

        $token = \Illuminate\Support\Facades\Password::createToken($user);
        $this->post(route('password.update'), [
            'token' => $token, 'email' => $user->email,
            'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue(auth()->validate(['email' => $user->email, 'password' => 'new-password']));
    }

    public function test_free_office_printing_is_refused_for_normal_shops(): void
    {
        $shop = $this->shop();
        $data = ['document' => UploadedFile::fake()->createWithContent('a.pdf', $this->pdf(1)), 'color_mode' => 'bw', 'copies' => 1];

        $this->get(route('customer.office_upload', $shop->slug))->assertRedirect(route('customer.upload', $shop->slug));
        $this->post(route('customer.office_submit', $shop->slug), $data)->assertRedirect(route('customer.upload', $shop->slug));
        $this->post(route('customer.office_nid_submit', $shop->slug), $data)->assertRedirect(route('customer.nid_upload', $shop->slug));
        $this->assertDatabaseCount('print_jobs', 0);
    }

    // ---- Uploads ------------------------------------------------------------

    public function test_php_file_cannot_be_uploaded_to_quick_print(): void
    {
        $this->actingAs($this->shop()->user);
        $file = UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;');

        $this->post(route('shop.quick_print'), ['document' => $file])->assertSessionHas('error_alert');
        foreach (['local', 'public'] as $disk) {
            $this->assertSame([], array_filter(Storage::disk($disk)->allFiles(), fn ($f) => str_ends_with($f, '.php')));
        }
    }

    public function test_text_file_with_html_is_previewed_as_plain_text(): void
    {
        $this->actingAs($this->shop()->user);
        Storage::disk('local')->put('share_temp/x.txt', '<html><script>alert(1)</script></html>');

        $response = $this->get(route('shop.quick_print.preview', 'x.txt'))->assertOk();
        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
    }

    public function test_customer_files_are_private(): void
    {
        $this->order($this->shop(), []);

        $this->assertCount(1, Storage::disk('local')->allFiles('print_uploads'));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_nid_upload_rejects_files_that_are_not_images(): void
    {
        $shop = $this->shop();
        $bad = 'data:image/png;base64,' . base64_encode(str_repeat('not an image ', 20));

        $this->post(route('customer.nid_submit', $shop->slug), ['front_cropped_data' => $bad, 'back_cropped_data' => $bad])
            ->assertSessionHasErrors('front_file');
        $this->assertDatabaseCount('print_jobs', 0);
    }

    public function test_nid_job_is_created_from_two_photos(): void
    {
        $shop = $this->shop();
        $this->post(route('customer.nid_submit', $shop->slug), [
            'front_file' => UploadedFile::fake()->image('f.jpg', 856, 540),
            'back_file' => UploadedFile::fake()->image('b.png', 856, 540),
        ])->assertSessionHasNoErrors();

        $job = PrintJob::sole();
        Storage::disk('local')->assertExists($job->file_path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($job->file_path));
    }

    // ---- Billing ------------------------------------------------------------

    public function test_pdf_pages_are_counted_by_the_server(): void
    {
        $counter = new PdfPageCounter();
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        $count = function (string $content) use ($counter, $path) {
            file_put_contents($path, $content);
            return $counter->count($path);
        };

        $this->assertSame(1, $count($this->pdf(1)));
        $this->assertSame(23, $count($this->pdf(23)));
        $this->assertSame(23, $count($this->pdf(23, compressed: true)));
        $this->assertNull($count($this->pdf(23, declaredCount: 1)));
        $this->assertNull($count('not a pdf'));
        $this->assertNull($count("%PDF-1.4\n1 0 obj\n<</Type/Pages/Kids[1 0 R]/Count 1>>\nendobj\ntrailer <</Root 1 0 R>>"));
        unlink($path);
    }

    public function test_customer_cannot_understate_pages(): void
    {
        $this->order($this->shop(), ['total_pages' => 1, 'doc_total_pages' => 1]);

        $job = PrintJob::sole();
        $this->assertSame(10, (int) $job->total_pages);
        $this->assertEquals(30, $job->total_amount);
        $this->assertFalse($job->needs_review);
    }

    public function test_page_range_is_cleaned_and_billed_exactly(): void
    {
        $shop = $this->shop();
        $this->order($shop, ['page_range' => '৮, 1-3, 2, 9-20']);
        $job = PrintJob::sole();
        $this->assertSame('1-3,8-10', $job->page_range);
        $this->assertEquals(18, $job->total_amount);

        foreach (['1" -print-to-default "', '1,,2', 'abc', '50-60'] as $bad) {
            $this->order($shop, ['page_range' => $bad])->assertSessionHasErrors('page_range');
        }
        $this->assertDatabaseCount('print_jobs', 1);
    }

    public function test_page_range_parser(): void
    {
        $this->assertSame('1-5,8', PageRange::parse('5-1, 8,8', 10)->value);
        $this->assertSame(2, PageRange::parse('1-999999', 2)->count);
        $this->assertNull(PageRange::parse('0', 10));
    }

    public function test_passport_paper_is_billed_per_page_and_switched_off_services_are_refused(): void
    {
        $shop = $this->shop();
        $this->order($shop, ['paper_size' => '4x6_passport', 'copies' => 2]);
        $this->assertEquals(600, PrintJob::sole()->total_amount);

        $shop->update(['has_passport_photo' => false, 'has_color_print' => false]);
        $this->order($shop, ['paper_size' => '4x6_passport'])->assertSessionHasErrors('paper_size');
        $this->order($shop, ['color_mode' => 'color'])->assertSessionHasErrors('color_mode');
        $this->order($shop, ['paper_size' => 'A4" -x "'])->assertSessionHasErrors('paper_size');
    }

    public function test_paid_job_with_unknown_page_count_waits_for_the_shopkeeper(): void
    {
        $shop = $this->shop();
        Transaction::create(['shop_id' => $shop->id, 'trx_id' => 'TRX1234567', 'amount' => 100, 'payment_method' => 'bkash', 'status' => 'completed']);
        $this->order($shop, ['payment_method' => 'bkash', 'payment_trx_id' => 'trx1234567'],
            UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.7\nbroken"));

        $job = PrintJob::sole();
        $this->assertTrue($job->needs_review);
        $this->assertSame('pending', $job->payment_status);
        $this->assertSame(1, $job->transactions()->count());
        $this->get(route('customer.status', $job->job_token))->assertOk()->assertSee('পেমেন্ট পাওয়া গেছে');
        $this->artisan('print:cleanup-orphaned');
        $this->assertSame('queued', $job->fresh()->print_status);

        $this->actingAs($shop->user)->get(route('shop.dashboard'))->assertSee('পেজ যাচাই করুন');
        $this->post(route('shop.jobs.approve', $job));
        $this->assertSame('paid', $job->fresh()->payment_status);
    }

    // ---- Payments -----------------------------------------------------------

    private function sms(Shop $shop, array $data)
    {
        return $this->withHeaders(['X-Agent-Token' => $shop->api_token])->postJson('/api/webhook/sms-payment', $data);
    }

    public function test_one_payment_releases_only_one_job(): void
    {
        $shop = $this->shop();
        $first = $this->job($shop, ['payment_trx_id' => 'TRX7654321']);
        $second = $this->job($shop, ['payment_trx_id' => 'TRX7654321']);
        $payment = ['trx_id' => 'TRX7654321', 'amount' => 10, 'method' => 'bkash'];

        $this->sms($shop, $payment)->assertJson(['status' => 'matched', 'job_token' => $first->job_token]);
        $this->sms($shop, $payment)->assertJson(['status' => 'already_used']);

        $this->assertSame('paid', $first->fresh()->payment_status);
        $this->assertSame('pending', $second->fresh()->payment_status);
        $this->order($shop, ['payment_method' => 'bkash', 'payment_trx_id' => 'TRX7654321'])->assertSessionHas('error_alert');
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_sms_prefers_trx_id_and_needs_a_full_unambiguous_phone_number(): void
    {
        $shop = $this->shop();
        $byPhone = $this->job($shop, ['customer_phone' => '01712345678']);

        $this->sms($shop, ['trx_id' => 'AAA1111111', 'amount' => 10, 'sender_phone' => '8'])->assertJson(['status' => 'recorded']);
        $this->assertSame('pending', $byPhone->fresh()->payment_status);

        $byTrx = $this->job($shop, ['payment_trx_id' => 'BBB2222222']);
        $this->sms($shop, ['trx_id' => 'BBB2222222', 'amount' => 10, 'sender_phone' => '01712345678'])
            ->assertJson(['job_token' => $byTrx->job_token]);

        $this->sms($shop, ['trx_id' => 'CCC3333333', 'amount' => 10, 'sender_phone' => '+8801712345678'])
            ->assertJson(['job_token' => $byPhone->job_token]);

        $this->job($shop, ['customer_phone' => '01799999999']);
        $this->job($shop, ['customer_phone' => '01799999999']);
        $this->sms($shop, ['trx_id' => 'DDD4444444', 'amount' => 10, 'sender_phone' => '01799999999'])->assertJson(['status' => 'recorded']);
        $this->sms($shop, ['trx_id' => null, 'amount' => null])->assertStatus(400);
    }

    private function fakeBkash(array $execute): void
    {
        Setting::set('bkash_pgw_enabled', 1);
        foreach (['app_key', 'app_secret', 'username', 'password'] as $key) {
            Setting::set("bkash_pgw_{$key}", 'x');
        }
        Http::fake([
            '*/token/grant' => Http::response(['id_token' => 't', 'statusCode' => '0000']),
            '*/execute' => Http::response($execute),
            '*/payment/status' => Http::response($execute),
        ]);
    }

    public function test_bkash_payment_of_another_order_or_a_smaller_amount_does_not_release(): void
    {
        $shop = $this->shop();
        $cheap = $this->job($shop, ['total_amount' => 1]);
        $expensive = $this->job($shop, ['total_amount' => 500]);
        $this->fakeBkash(['transactionStatus' => 'Completed', 'trxID' => 'BK1', 'amount' => '1', 'merchantInvoiceNumber' => $cheap->job_token]);

        $this->get(route('payment.bkash.callback', $expensive->job_token) . '?status=success&paymentID=P1')
            ->assertRedirect(route('customer.status', $cheap->job_token));

        $this->assertSame('pending', $expensive->fresh()->payment_status);
        $this->assertSame('paid', $cheap->fresh()->payment_status);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_bkash_underpayment_is_recorded_but_not_released(): void
    {
        $job = $this->job($this->shop(), ['total_amount' => 500]);
        $this->fakeBkash(['transactionStatus' => 'Completed', 'trxID' => 'BK2', 'amount' => '5', 'merchantInvoiceNumber' => $job->job_token]);

        $this->get(route('payment.bkash.callback', $job->job_token) . '?status=success&paymentID=P1')->assertSessionHas('error_alert');
        $this->assertSame('pending', $job->fresh()->payment_status);
    }

    public function test_bkash_checkout_is_refused_for_cancelled_jobs(): void
    {
        $this->fakeBkash([]);
        $job = $this->job($this->shop(), ['payment_status' => 'cancelled', 'print_status' => 'cancelled']);
        $this->get(route('payment.bkash.checkout', $job->job_token))->assertRedirect(route('customer.status', $job->job_token));
        Http::assertNothingSent();
    }

    // ---- Agent, shop, admin -------------------------------------------------

    public function test_agent_gets_a_job_once_with_the_chosen_printer_and_deletes_the_file(): void
    {
        $shop = $this->shop();
        $printer = Printer::create(['shop_id' => $shop->id, 'name' => 'P', 'system_printer_name' => 'HP 1', 'type' => 'bw']);
        $job = $this->job($shop, ['payment_status' => 'paid', 'printer_id' => $printer->id]);
        $headers = ['X-Agent-Token' => $shop->api_token];

        $this->getJson('/api/agent/jobs', $headers)->assertOk()->assertJsonFragment(['target_printer' => 'HP 1']);
        $this->getJson('/api/agent/jobs', $headers)->assertOk()->assertJsonMissing(['job_token' => $job->job_token]);
        $this->get("/api/agent/jobs/{$job->job_token}/file", $headers)->assertOk();
        $this->postJson("/api/agent/jobs/{$job->job_token}/printed", [], $headers)->assertOk();
        Storage::disk('local')->assertMissing($job->file_path);
    }

    public function test_files_saved_by_the_old_version_still_print(): void
    {
        $shop = $this->shop();
        $job = $this->job($shop, ['payment_status' => 'paid']);
        Storage::disk('public')->put($job->file_path, 'old');
        Storage::disk('local')->delete($job->file_path);

        $headers = ['X-Agent-Token' => $shop->api_token];
        $this->get("/api/agent/jobs/{$job->job_token}/file", $headers)->assertOk();
        $this->postJson("/api/agent/jobs/{$job->job_token}/printed", [], $headers)->assertOk();
        Storage::disk('public')->assertMissing($job->file_path);
    }

    public function test_quick_print_refuses_another_shops_printer(): void
    {
        $other = Printer::create(['shop_id' => $this->shop()->id, 'name' => 'P', 'system_printer_name' => 'X', 'type' => 'bw']);
        $this->actingAs($this->shop()->user);
        $data = ['document' => UploadedFile::fake()->createWithContent('a.pdf', $this->pdf(4)), 'color_mode' => 'bw', 'copies' => 1];

        $this->post(route('shop.quick_print.submit'), $data + ['printer_id' => $other->id])->assertSessionHasErrors('printer_id');
        $this->post(route('shop.quick_print.submit'), $data)->assertSessionHasNoErrors();
        $this->assertSame(4, (int) PrintJob::sole()->total_pages);
        $this->assertNull(PrintJob::sole()->printer_id);
    }

    public function test_malicious_file_name_cannot_break_out_of_the_dashboard_markup(): void
    {
        $shop = $this->shop();
        $this->job($shop, ['original_name' => "x');alert(1);//\"><img src=x>.pdf"]);

        $html = $this->actingAs($shop->user)->get(route('shop.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('<img src=x>', $html);
        $this->assertDoesNotMatchRegularExpression('/onclick="[^"]*alert\(1\)/', $html);
    }

    public function test_agent_package_link_is_signed_and_carries_no_token(): void
    {
        $shop = $this->shop();
        $this->actingAs($shop->user)->get(route('shop.agent_setup'))->assertOk()
            ->assertDontSee('/download/package/' . $shop->api_token);

        $this->get("/download/package/{$shop->id}")->assertForbidden();
        $this->get(URL::temporarySignedRoute('agent_download_zip_public', now()->addMinute(), ['shop' => $shop->id]))->assertOk();
    }

    public function test_regenerating_the_token_disables_the_old_one(): void
    {
        $shop = $this->shop();
        $old = $shop->api_token;
        $this->actingAs($shop->user)->post(route('shop.agent_token.regenerate'))->assertRedirect();

        $this->postJson('/api/agent/heartbeat', [], ['X-Agent-Token' => $old])->assertUnauthorized();
        $this->postJson('/api/agent/heartbeat', [], ['X-Agent-Token' => $shop->fresh()->api_token])->assertOk();
    }

    public function test_subscription_is_approved_once_and_trx_id_cannot_be_reused(): void
    {
        $shop = $this->shop(['is_lifetime' => false, 'subscription_expires_at' => now()->addDay()]);
        $data = ['plan' => 'monthly_starter', 'payment_method' => 'bkash', 'sender_number' => '01712345678', 'transaction_id' => 'SUB1234567'];
        $this->actingAs($shop->user)->post(route('shop.subscription.purchase'), $data)->assertSessionHasNoErrors();
        $this->post(route('shop.subscription.purchase'), $data)->assertSessionHasErrors('transaction_id');
        $this->post(route('shop.subscription.purchase'), ['transaction_id' => "A'<img src=x>"] + $data)->assertSessionHasErrors('transaction_id');

        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $url = route('admin.subscriptions.approve', ShopSubscription::sole());
        $this->postJson($url)->assertOk();
        $expires = $shop->fresh()->subscription_expires_at;
        $this->postJson($url)->assertStatus(409);
        $this->postJson(route('admin.subscriptions.reject', ShopSubscription::sole()))->assertStatus(409);
        $this->assertEquals($expires, $shop->fresh()->subscription_expires_at);
        $this->assertSame('approved', ShopSubscription::sole()->status);
    }

    public function test_saved_secrets_are_not_shown_and_blank_keeps_them(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->post(route('admin.settings.update'), ['bkash_pgw_app_secret' => 'S3cr3t-value', 'mail_password' => 'M4il-value']);
        $this->get(route('admin.settings'))->assertOk()->assertDontSee('S3cr3t-value')->assertDontSee('M4il-value');

        $this->post(route('admin.settings.update'), ['hotline_number' => '1']);
        $this->assertSame('S3cr3t-value', Setting::get('bkash_pgw_app_secret'));
    }

    public function test_saved_smtp_settings_are_used_for_all_mail(): void
    {
        config(['mail.default' => 'log']);
        $this->app->forgetInstance('mail.manager');
        foreach (['host' => 'smtp.example.com', 'port' => '465', 'username' => 'u', 'password' => 'p', 'encryption' => 'ssl', 'from_address' => 'a@example.com', 'from_name' => 'N'] as $k => $v) {
            Setting::set("mail_{$k}", $v);
        }

        $transport = $this->app->make('mail.manager')->mailer()->getSymfonyTransport();
        $this->assertSame('smtps://smtp.example.com', (string) $transport);
        $this->assertSame('a@example.com', config('mail.from.address'));
    }

    public function test_contact_message_reaches_the_admin(): void
    {
        $this->post(route('contact.submit'), ['name' => 'Karim', 'phone' => '017', 'message' => 'Hello <b>there</b>'])->assertSessionHas('success');
        $this->assertSame(1, ContactMessage::count());
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get(route('admin.messages'))
            ->assertSee('Karim')->assertDontSee('<b>there</b>', false);
    }

    public function test_cleanup_removes_old_files_but_keeps_paid_queue(): void
    {
        $shop = $this->shop();
        $unpaid = $this->job($shop);
        $cancelled = $this->job($shop, ['print_status' => 'cancelled', 'payment_status' => 'cancelled']);
        $paid = $this->job($shop, ['payment_status' => 'paid']);
        $fresh = null;
        $this->travel(25)->hours();
        $fresh = $this->job($shop);

        $this->artisan('print:cleanup-orphaned')->assertSuccessful();

        Storage::disk('local')->assertMissing([$unpaid->file_path, $cancelled->file_path]);
        Storage::disk('local')->assertExists([$paid->file_path, $fresh->file_path]);
        $this->assertSame('cancelled', $unpaid->fresh()->print_status);
        $this->assertSame('queued', $paid->fresh()->print_status);
    }

    public function test_csv_export_neutralises_formulas(): void
    {
        $shop = $this->shop();
        $this->job($shop, ['payment_status' => 'paid', 'print_status' => 'printed', 'original_name' => '=HYPERLINK("http://x")', 'pickup_reference' => '=1+1']);

        $csv = $this->actingAs($shop->user)->get(route('shop.reports.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'=1+1", $csv);
    }

    public function test_crash_log_hides_secrets(): void
    {
        $this->app->instance('request', \Illuminate\Http\Request::create('/x?token=abc123&ok=1', 'POST', [
            'password' => 'hunter2', 'front_cropped_data' => 'QUJD',
        ]));
        $log = SystemCrashLogger::logException(new \RuntimeException('boom'));

        $this->assertStringNotContainsString('abc123', $log->url . $log->payload);
        $this->assertStringNotContainsString('hunter2', $log->payload);
        $this->assertStringNotContainsString('QUJD', $log->payload);
    }

    public function test_app_runs_on_bangladesh_time(): void
    {
        $this->assertSame('Asia/Dhaka', config('app.timezone'));
    }

    public function test_failed_prints_stay_visible_so_they_can_be_retried(): void
    {
        $shop = $this->shop();
        $job = $this->job($shop, ['payment_status' => 'paid', 'print_status' => 'failed', 'cancel_reason' => 'Paper jam']);
        $this->actingAs($shop->user);

        $page = $this->get('/shop/dashboard')->assertOk()->assertSee($job->job_token)->assertSee('Paper jam');
        $this->assertStringNotContainsString('\\" class', $page->getContent());
        $this->getJson('/shop/live-status')
            ->assertJsonPath('pending_jobs.0.job_token', $job->job_token)
            ->assertJsonPath('pending_jobs.0.cancel_reason', 'Paper jam');

        $this->post("/shop/jobs/{$job->id}/reprint");
        $this->assertSame('queued', $job->fresh()->print_status);
    }
}
