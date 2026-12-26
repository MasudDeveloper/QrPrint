<?php

namespace App\Providers;

use App\Models\Setting;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Enforce HTTPS in production or behind reverse proxies (Nginx/Cloudflare)
        // This is required for PWA installation, Service Worker and Web Share Target.
        if (app()->environment('production') || config('app.force_https') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // Many customers of one shop share its Wi-Fi address, so the limit is per shop as well.
        RateLimiter::for('print-submit', fn (Request $request) => Limit::perMinute(30)->by($request->ip() . '|' . $request->route('slug')));
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        $this->useSavedMailSettings();

        // Custom Branded Bengali Email for Password Reset
        \Illuminate\Auth\Notifications\ResetPassword::toMailUsing(function ($notifiable, $token) {
            $resetUrl = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            return (new \Illuminate\Notifications\Messages\MailMessage)
                ->subject('PrintSheba — পাসওয়ার্ড রিসেট করার লিঙ্ক')
                ->greeting('প্রিয় ' . ($notifiable->name ?? 'গ্রাহক') . ',')
                ->line('আপনার PrintSheba (প্রিন্ট সেবা) একাউন্টের পাসওয়ার্ড পরিবর্তনের একটি অনুরোধ পাওয়া গেছে।')
                ->action('পাসওয়ার্ড রিসেট করুন', $resetUrl)
                ->line('এই সিকিউর রিসেট লিঙ্কটির মেয়াদ আগামী ৬০ মিনিট পর্যন্ত কার্যকর থাকবে।')
                ->line('আপনি যদি এই অনুরোধটি না করে থাকেন, তবে কোনো পদক্ষেপ নেওয়ার প্রয়োজন নেই। আপনার একাউন্ট সম্পূর্ণ সুরক্ষিত আছে।')
                ->salutation('ধন্যবাদান্তে, PrintSheba টিম');
        });
    }

    /**
     * Send every mail (password resets included) through the SMTP account saved in the
     * admin panel. Read when the mailer is first needed, so other requests cost no query.
     */
    private function useSavedMailSettings(): void
    {
        $this->app->beforeResolving('mail.manager', function () {
            if (config('mail.default') === 'array') {
                return;
            }

            try {
                $saved = Setting::where('key', 'like', 'mail_%')->pluck('value', 'key');
            } catch (\Throwable) {
                return; // Database not ready: keep the .env settings.
            }

            if (!$saved->get('mail_host') || !$saved->get('mail_username')) {
                return;
            }

            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => $saved['mail_host'],
                'mail.mailers.smtp.port' => (int) ($saved->get('mail_port') ?: 587),
                'mail.mailers.smtp.username' => $saved['mail_username'],
                'mail.mailers.smtp.password' => $saved->get('mail_password') ?: config('mail.mailers.smtp.password'),
                // "smtps" is implicit TLS (port 465); "smtp" upgrades with STARTTLS (port 587).
                'mail.mailers.smtp.scheme' => $saved->get('mail_encryption') === 'ssl' ? 'smtps' : 'smtp',
                'mail.mailers.smtp.url' => null,
                'mail.from.address' => $saved->get('mail_from_address') ?: config('mail.from.address'),
                'mail.from.name' => $saved->get('mail_from_name') ?: config('mail.from.name'),
            ]);
        });
    }
}
