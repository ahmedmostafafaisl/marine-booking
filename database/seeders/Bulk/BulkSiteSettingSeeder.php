<?php

namespace Database\Seeders\Bulk;

/**
 * The website's contact details and social links, so the footer of a demo database is not empty. Only these two groups: everything else on the website keeps its own default
 * until someone edits it in the dashboard. A setting that already has a value (someone edited it) is never overwritten. Every address here is made up: example domains and a
 * phone number in the reserved fictional range, none of it reaches a real person.
 * Volume at scale 1: 11 rows.
 * Prerequisites: none.
 */
class BulkSiteSettingSeeder extends BulkSeeder
{
    private const SETTINGS = [
        'contact.email' => 'hello@marine-booking.example',
        'contact.phone' => '+966 11 555 0100',
        'contact.whatsapp' => '+966 55 555 0100',
        'contact.address.en' => 'King Road, Jeddah Marina, Saudi Arabia',
        'contact.address.ar' => 'طريق الملك، مرسى جدة، المملكة العربية السعودية',
        'contact.working_hours.en' => 'Every day, 9am to 10pm',
        'contact.working_hours.ar' => 'يوميًا من 9 صباحًا حتى 10 مساءً',
        'social.instagram' => 'https://instagram.example/marinebooking',
        'social.facebook' => 'https://facebook.example/marinebooking',
        'social.x' => 'https://x.example/marinebooking',
        'social.youtube' => 'https://youtube.example/@marinebooking',
    ];

    protected function seed(): void
    {
        $now = $this->ts($this->now);

        $this->insert('site_settings', array_map(
            fn (string $key, string $value) => ['key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now],
            array_keys(self::SETTINGS),
            self::SETTINGS
        ));
    }
}
