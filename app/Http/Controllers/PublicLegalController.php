<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use Illuminate\Http\Request;

class PublicLegalController extends Controller
{
    /**
     * Build shared branding & contact data safely so public legal/support pages
     * always render with HTTP 200 even if optional settings are missing.
     */
    protected function sharedData(Request $request): array
    {
        $lang = strtolower((string) $request->query('lang', 'en'));
        if (!in_array($lang, ['en', 'ar'], true)) {
            $lang = 'en';
        }

        $supportEmail = 'support@salasel.com';
        $supportPhone = '+965 1800 0000';
        $supportPhoneBadge = 'Support Line';
        $supportWhatsapp = '+965 9876 5432';
        $supportEmailEnabled = true;
        $supportCallEnabled = true;
        $supportWhatsappEnabled = true;
        $websiteUrl = 'https://salasil.info';

        try {
            $email = trim((string) AppSetting::get('support_email_address', ''));
            if ($email !== '') {
                $supportEmail = $email;
            }
            $phone = trim((string) AppSetting::get('support_call_phone', ''));
            if ($phone !== '') {
                $supportPhone = $phone;
            }
            $badge = trim((string) AppSetting::get('support_call_badge', ''));
            if ($badge !== '') {
                $supportPhoneBadge = $badge;
            }
            $wa = trim((string) AppSetting::get('support_whatsapp_number', ''));
            if ($wa !== '') {
                $supportWhatsapp = $wa;
            }
            $supportEmailEnabled = filter_var(AppSetting::get('support_email_enabled', true), FILTER_VALIDATE_BOOLEAN);
            $supportCallEnabled = filter_var(AppSetting::get('support_call_enabled', true), FILTER_VALIDATE_BOOLEAN);
            $supportWhatsappEnabled = filter_var(AppSetting::get('support_whatsapp_enabled', true), FILTER_VALIDATE_BOOLEAN);

            $site = trim((string) AppSetting::get('about_website', ''));
            if ($site !== '') {
                $websiteUrl = $site;
            }
        } catch (\Throwable $e) {
            // Keep safe defaults if database settings are unavailable.
        }

        $waDigits = preg_replace('/\D+/', '', $supportWhatsapp);
        $telDigits = preg_replace('/[^\d+]+/', '', $supportPhone);

        return [
            'initialLang'            => $lang,
            'supportEmail'           => $supportEmail,
            'supportPhone'           => $supportPhone,
            'supportPhoneHref'       => 'tel:' . $telDigits,
            'supportPhoneBadge'      => $supportPhoneBadge,
            'supportWhatsapp'        => $supportWhatsapp,
            'supportWhatsappHref'    => $waDigits !== '' ? 'https://wa.me/' . $waDigits : '',
            'supportEmailEnabled'    => $supportEmailEnabled,
            'supportCallEnabled'     => $supportCallEnabled,
            'supportWhatsappEnabled' => $supportWhatsappEnabled,
            'websiteUrl'             => $websiteUrl,
            'lastUpdatedEn'          => 'March 2026',
            'lastUpdatedAr'          => 'مارس 2026',
        ];
    }

    /**
     * Public Privacy Policy page (App Store & Google Play compliant).
     */
    public function privacyPolicy(Request $request)
    {
        return view('public.legal.privacy', array_merge(
            $this->sharedData($request),
            ['activePage' => 'privacy']
        ));
    }

    /**
     * Public Terms of Service page.
     */
    public function terms(Request $request)
    {
        return view('public.legal.terms', array_merge(
            $this->sharedData($request),
            ['activePage' => 'terms']
        ));
    }

    /**
     * Public Support & Help Center page (App Store Support URL).
     */
    public function support(Request $request)
    {
        return view('public.legal.support', array_merge(
            $this->sharedData($request),
            ['activePage' => 'support']
        ));
    }
}
