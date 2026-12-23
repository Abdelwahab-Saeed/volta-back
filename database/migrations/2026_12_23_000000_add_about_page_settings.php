<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The storefront's "About us" page becomes editable from the dashboard (admin "صفحة من نحن"): an image and
 * a text per language in the storefront's light format (## headings, - lists, **bold**, links).
 *
 * Until now the page's text was written in the storefront's code; it is copied here so the page looks the
 * same after deploying and the admin starts from it. A key that already has a row is left alone, so
 * running this again never overwrites what an admin saved.
 */
return new class extends Migration
{
    private const AR = <<<'TEXT'
## شركة فولتا للاستبليزر وحلول الكهرباء

شركة فولتا للاستبليزر وحلول الكهرباء هي شركة رائدة في تقديم حلول متكاملة ومبتكرة في مجال الكهرباء مع خبرة عالية في المجال، حيث أن شركة فولتا من الشركات ذات المسئولية المحدودة وهي امتداد لشركة الهندسية للحماية الكهربائية والتي تم تأسيسها في عام 2011، كما أن فولتا هي الوكيل الحصري لماركة **STABILIZER VOLTA** والتي تقدم أفضل أنواع مثبتات ومحولات الجهد الكهربائي في مصر. كما أنها الوكيل الحصري لماركة **VOLTAFY** والتي تقدم أجهزة الحماية الكهربائية المتنوعة والعديد من المنتجات ذات الصلة والتي أثبتت كفاءتها على مدار سنوات بالسوق المصري.

## رؤيتنا

أن نكون من الشركات الرائدة في مجال أنظمة تثبيت الجهد الكهربائي وحلول الطاقة في مصر، من خلال الابتكار المستمر والالتزام بأعلى معايير الجودة.

## رسالتنا

تقديم حلول كهربائية فعالة وآمنة لتسهيل حياة العميل، مع توفير خدمة عملاء متميزة ودعم فني مستمر.

## ماذا نقدم؟

- أجهزة استبليزر (مثبتات جهد) بمختلف القدرات للاستخدام المنزلي والتجاري والصناعي.
- حلول حماية من ارتفاع وانخفاض الجهد الكهربائي.
- تصميم وتنفيذ اللوحات الكهربائية بمختلف أنواعها.
- توفير أجهزة UPS.
- أجهزة وتقنيات المنازل الذكية.
- استشارات فنية لاختيار الحلول المناسبة.
- خدمات صيانة ودعم فني متخصص.

## لماذا فولتا؟

- جودة عالية ومعايير أمان.
- خبرة عملية في مجال حلول الكهرباء.
- ضمان قوي.
- التزام بالمواعيد وخدمة ما بعد البيع.
- فريق فني مدرب ومتخصص على أعلى مستوى.
- خدمة عملاء لتلبية متطلبات العميل.

## عملاؤنا

نفخر بخدمة شريحة واسعة من العملاء تشمل الأفراد، الشركات، المصانع، محلات الأدوات الكهربائية، معارض الأجهزة الكهربائية، ونسعى دائماً لبناء علاقات طويلة الأمد قائمة على الثقة والمصداقية.
TEXT;

    private const EN = <<<'TEXT'
## Volta Stabilizer & Electrical Solutions

Volta Stabilizer & Electrical Solutions is a leading company providing integrated and innovative electrical solutions with extensive experience in the field. Volta is a limited liability company and an extension of Al-Handasia for Electrical Protection, which was established in 2011. Volta is the exclusive agent of the **STABILIZER VOLTA** brand, offering some of the best voltage stabilizers and transformers in Egypt. It is also the exclusive agent of the **VOLTAFY** brand, which provides a wide range of electrical protection devices and related products that have proven their efficiency over years in the Egyptian market.

## Our Vision

To be one of the leading companies in voltage stabilization systems and energy solutions in Egypt through continuous innovation and commitment to the highest quality standards.

## Our Mission

To provide effective and safe electrical solutions that simplify our customers' lives, while delivering outstanding customer service and continuous technical support.

## What We Offer

- Stabilizers (voltage regulators) with various capacities for residential, commercial, and industrial use.
- Protection solutions against voltage surges and drops.
- Design and implementation of electrical panels of all types.
- Supply of UPS systems.
- Smart home devices and technologies.
- Technical consultations to select the most suitable solutions.
- Maintenance services and specialized technical support.

## Why Volta?

- High quality and safety standards.
- Practical expertise in electrical solutions.
- Strong warranty.
- Commitment to deadlines and after-sales service.
- Highly trained and specialized technical team.
- Dedicated customer service to meet client requirements.

## Our Clients

We are proud to serve a wide range of clients including individuals, companies, factories, electrical supply stores, and electrical appliance showrooms. We always strive to build long-term relationships based on trust and credibility.
TEXT;

    private function defaults(): array
    {
        return [
            'about_content_ar' => self::AR,
            'about_content_en' => self::EN,
            'about_image' => null,
        ];
    }

    public function up(): void
    {
        foreach ($this->defaults() as $key => $value) {
            if (DB::table('settings')->where('key', $key)->doesntExist()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => $value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_keys($this->defaults()))->delete();
    }
};
