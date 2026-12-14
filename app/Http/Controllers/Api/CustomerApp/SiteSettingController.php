<?php

namespace App\Http\Controllers\Api\CustomerApp;

use App\Services\SiteSettings;

/** The same content for the customer app, in its own answer shape: GET /customer-app/site-settings and GET /customer-app/settings/chat. Open to guests. */
class SiteSettingController extends CustomerAppController
{
    public function __construct(private readonly SiteSettings $settings) {}

    public function index()
    {
        return $this->ok($this->settings->payload());
    }

    public function chat()
    {
        return $this->ok($this->settings->chat());
    }
}
