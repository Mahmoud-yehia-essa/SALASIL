<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BrevoMailerService
{
    private const ENDPOINT = 'https://api.brevo.com/v3/smtp/email';
    private const DEFAULT_LOGO_URL = 'https://salasil.info/logo.png';

    /**
     * Send a localized email upon registration informing the user that their account
     * has been created and is awaiting administration approval.
     */
    public function sendRegistrationPendingEmail(User $user, ?string $locale = null): bool
    {
        $lang = $this->normalizeLocale($locale ?? $user->locale ?? 'en');
        $isDriver = ($user->role === 'driver');
        $isCompany = ($user->role === 'company_customer');

        $subjects = [
            'en' => $isDriver
                ? 'Salasil Captain — Registration Received (Pending Admin Approval)'
                : 'Salasil Logistics — Account Created (Pending Admin Approval)',
            'ar' => $isDriver
                ? 'سلاسل كابتن — تم استلام تسجيلك (بانتظار اعتماد الإدارة)'
                : 'سلاسل للخدمات اللوجستية — تم إنشاء حسابك (بانتظار اعتماد الإدارة)',
            'ur' => $isDriver
                ? 'سلاسل کیپٹن — رجسٹریشن موصول ہو گئی (انتظامی منظوری کے انتظار میں)'
                : 'سلاسل لاجسٹکس — اکاؤنٹ بن گیا (انتظامی منظوری کے انتظار میں)',
        ];

        $html = view('emails.registration_pending', $this->buildViewData($user, $lang, $isDriver, $isCompany))->render();

        return $this->sendHtmlEmail($user, $subjects[$lang], $html, 'registration_pending');
    }

    /**
     * Send a creative, celebratory localized welcome email once the administration
     * approves and activates the user's account.
     */
    public function sendAccountApprovedEmail(User $user, ?string $locale = null): bool
    {
        $lang = $this->normalizeLocale($locale ?? $user->locale ?? 'en');
        $isDriver = ($user->role === 'driver');
        $isCompany = ($user->role === 'company_customer');

        $subjects = [
            'en' => $isDriver
                ? 'You’re Approved, Captain! Welcome to the Salasil Road'
                : 'Your Salasil Account is Approved — Let’s Move Forward Together!',
            'ar' => $isDriver
                ? 'تهانينا يا كابتن! تم اعتماد حسابك وانطلقت رحلتك مع سلاسل'
                : 'تم اعتماد حسابك في سلاسل! أهلاً بك في عالم الخدمات اللوجستية الذكية',
            'ur' => $isDriver
                ? 'مبارک ہو کیپٹن! آپ کا سلاسل اکاؤنٹ منظور ہو گیا ہے'
                : 'آپ کا سلاسل اکاؤنٹ منظور ہو گیا — اسمارٹ لاجسٹکس کے سفر میں خوش آمدید!',
        ];

        $html = view('emails.account_approved', $this->buildViewData($user, $lang, $isDriver, $isCompany))->render();

        return $this->sendHtmlEmail($user, $subjects[$lang], $html, 'account_approved');
    }

    /**
     * Backwards-compatible alias.
     */
    public function sendWelcomeEmail(User $user, string $locale = 'en'): bool
    {
        return $this->sendAccountApprovedEmail($user, $locale);
    }

    private function normalizeLocale(?string $locale): string
    {
        $lang = strtolower(substr(trim((string) $locale), 0, 2));

        return in_array($lang, ['en', 'ar', 'ur'], true) ? $lang : 'en';
    }

    private function buildViewData(User $user, string $lang, bool $isDriver, bool $isCompany): array
    {
        $fullName = trim(($user->fname ?? '') . ' ' . ($user->lname ?? '')) ?: ($user->fname ?? 'Member');
        $logoUrl = trim((string) config('services.brevo.logo_url', self::DEFAULT_LOGO_URL)) ?: self::DEFAULT_LOGO_URL;

        return [
            'lang'       => $lang,
            'isRtl'      => in_array($lang, ['ar', 'ur'], true),
            'fullName'   => $fullName,
            'isDriver'   => $isDriver,
            'isCompany'  => $isCompany,
            'clientCode' => $user->client_code ?: ('SL-' . $user->id),
            'email'      => $user->email,
            'phone'      => trim((string) ($user->country_code ?? '') . ' ' . (string) ($user->phone ?? '')),
            'logoUrl'    => $logoUrl,
        ];
    }

    private function sendHtmlEmail(User $user, string $subject, string $html, string $context): bool
    {
        $apiKey = trim((string) config('services.brevo.api_key'));
        $senderEmail = trim((string) config('services.brevo.sender_email'));
        $senderName = trim((string) config('services.brevo.sender_name', 'SALASIL')) ?: 'SALASIL';

        if ($apiKey === '' || $senderEmail === '' || empty($user->email)) {
            return false;
        }

        $fullName = trim(($user->fname ?? '') . ' ' . ($user->lname ?? '')) ?: ($user->fname ?? 'Member');

        try {
            $response = Http::timeout(8)
                ->withHeaders([
                    'api-key'      => $apiKey,
                    'accept'       => 'application/json',
                    'content-type' => 'application/json',
                ])
                ->post(self::ENDPOINT, [
                    'sender' => [
                        'name'  => $senderName,
                        'email' => $senderEmail,
                    ],
                    'to' => [
                        [
                            'email' => $user->email,
                            'name'  => $fullName,
                        ],
                    ],
                    'subject'     => $subject,
                    'htmlContent' => $html,
                ]);

            if ($response->successful()) {
                return true;
            }

            Log::warning("Brevo {$context} email failed", [
                'user_id' => $user->id,
                'status'  => $response->status(),
                'body'    => $response->body(),
            ]);

            return false;
        } catch (\Throwable $e) {
            Log::warning("Brevo {$context} email exception: " . $e->getMessage(), [
                'user_id' => $user->id,
            ]);

            return false;
        }
    }
}
