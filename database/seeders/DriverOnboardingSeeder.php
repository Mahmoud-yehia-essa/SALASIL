<?php

namespace Database\Seeders;

use App\Models\OnboardingScreen;
use Illuminate\Database\Seeder;

class DriverOnboardingSeeder extends Seeder
{
    /**
     * Seed 3 professional multilingual (EN / AR / UR) onboarding screens
     * strictly for the Salasil Driver App (app_type = 'driver'),
     * without touching any Customer App slides.
     */
    public function run(): void
    {
        $slides = [
            [
                'sort_order'     => 1,
                'title_en'       => 'Accept Freight Trips Instantly',
                'title_ar'       => 'استقبل طلبات الشحن بسهولة',
                'title_ur'       => 'فریٹ ٹرپس فوری قبول کریں',
                'description_en' => 'Receive verified local and cross-border cargo requests matching your truck type, with clear pickup schedules and full trip details.',
                'description_ar' => 'احصل على طلبات نقل محلية وعابرة للحدود مطابقة لنوع شاحنتك، مع مواعيد تحميل واضحة وكافة تفاصيل الرحلة.',
                'description_ur' => 'اپنے ٹرک کی قسم کے مطابق مقامی اور بین الاقوامی کارگو آرڈرز واضح لوڈنگ اوقات اور مکمل تفصیلات کے ساتھ حاصل کریں۔',
                'image'          => 'driver_onboarding_1_trips.jpg',
                'app_type'       => 'driver',
                'status'         => 'active',
                'is_active'      => true,
            ],
            [
                'sort_order'     => 2,
                'title_en'       => 'Trip Stages & Digital POD',
                'title_ar'       => 'تحديث مراحل الرحلة وإثبات التسليم',
                'title_ur'       => 'ٹرپ مراحل اور ڈیجیٹل رسید',
                'description_en' => 'Update each trip milestone from arrival and loading to final delivery in one tap, and capture recipient signatures digitally.',
                'description_ar' => 'حدّث مراحل رحلتك خطوة بخطوة من الوصول والتحميل حتى التسليم بضغطة زر، ووثّق توقيع المستلم وإثبات التسليم رقمياً.',
                'description_ur' => 'آمد اور لوڈنگ سے لے کر حتمی ڈیلیوری تک ہر مرحلہ ایک کلک میں اپ ڈیٹ کریں اور وصول کنندہ کے دستخط ڈیجیٹل طور پر محفوظ کریں۔',
                'image'          => 'driver_onboarding_2_delivery.jpg',
                'app_type'       => 'driver',
                'status'         => 'active',
                'is_active'      => true,
            ],
            [
                'sort_order'     => 3,
                'title_en'       => 'Manage Your Truck & Documents',
                'title_ar'       => 'أدِر شاحنتك ومستنداتك من مكان واحد',
                'title_ur'       => 'اپنے ٹرک اور دستاویزات کو منظم رکھیں',
                'description_en' => 'Keep your vehicle details, official driver documents, and completed trip records organized in one place with instant support whenever you need it.',
                'description_ar' => 'نظّم بيانات شاحنتك ومستنداتك الرسمية وسجل رحلاتك المكتملة بسهولة، مع إشعارات فورية ودعم متواصل في أي وقت.',
                'description_ur' => 'اپنی گاڑی کی تفصیلات، سرکاری دستاویزات اور مکمل ٹرپس کا ریکارڈ ایک ہی جگہ محفوظ رکھیں، فوری اطلاعات اور مکمل سپورٹ کے ساتھ۔',
                'image'          => 'driver_onboarding_3_earnings.jpg',
                'app_type'       => 'driver',
                'status'         => 'active',
                'is_active'      => true,
            ],
        ];

        // Cleanly replace any old placeholder driver-only slides (never touches customer or both)
        $existingDriverSlides = OnboardingScreen::where('app_type', 'driver')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($slides as $index => $slideData) {
            if (isset($existingDriverSlides[$index])) {
                $existingDriverSlides[$index]->update($slideData);
            } else {
                OnboardingScreen::create($slideData);
            }
        }

        // Remove any extra leftover placeholder driver slides beyond the 3
        if ($existingDriverSlides->count() > count($slides)) {
            foreach ($existingDriverSlides->slice(count($slides)) as $extra) {
                $extra->delete();
            }
        }
    }
}
