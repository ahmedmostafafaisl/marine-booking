<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Api\BaseApiController;
use App\Services\SiteSettings;

/** The website's content as an app reads it, with no sign-in: every setting (header, sections, footer, contact, social links, chat) and the chat paragraph on its own. */
class SiteSettingController extends BaseApiController
{
    public function __construct(private readonly SiteSettings $settings) {}

    public function index()
    {
        return $this->success($this->settings->payload(), 'Settings retrieved.');
    }

    public function chat()
    {
        return $this->success($this->settings->chat(), 'Chat settings retrieved.');
    }
}
