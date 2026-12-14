<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Services\SiteSettings;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The website's content, edited from the dashboard: the header, the home page sections, the about page, the footer, the contact details, the social links and the chat paragraph. */
class SiteSettingController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly SiteSettings $settings) {}

    public function index(): RedirectResponse
    {
        $this->authorize('view', SiteSetting::class);

        return redirect()->route('admin.settings.show', array_key_first($this->settings->schema()));
    }

    public function show(string $group): View
    {
        $this->authorize('view', SiteSetting::class);
        abort_unless(isset($this->settings->schema()[$group]), 404);

        return view('admin.settings.show', ['group' => $group, 'groups' => array_keys($this->settings->schema()), 'fields' => $this->settings->group($group)]);
    }

    public function update(Request $request, string $group): RedirectResponse
    {
        $this->authorize('update', SiteSetting::class);
        abort_unless(isset($this->settings->schema()[$group]), 404);

        $data = $request->validate($this->rules($group));
        $files = [];
        foreach ($this->settings->schema()[$group] as $field => $spec) {
            if ($spec['type'] === 'image') {
                $files[$field] = $request->file($field);
            }
        }

        $this->settings->save($group, $data + $request->only(array_map(fn ($f) => "remove_{$f}", array_keys($this->settings->schema()[$group]))), $files);

        return redirect()->route('admin.settings.show', $group)->with('status', __('admin.settings.saved'));
    }

    /** @return array<string, mixed> */
    private function rules(string $group): array
    {
        // A link may be a page of the site ("/about"), an anchor ("#download-app"), a mail or phone link, or an http(s) address: never a script.
        $link = ['nullable', 'string', 'max:500', 'regex:/^(https?:\/\/|\/|#|mailto:|tel:)\S*$/i'];
        $rules = [];

        foreach ($this->settings->schema()[$group] as $field => $spec) {
            $base = match ($spec['type']) {
                'text' => ['nullable', 'string', 'max:255'],
                'textarea' => ['nullable', 'string', 'max:3000'],
                'link' => $link,
                'url' => ['nullable', 'string', 'max:500', 'regex:/^https?:\/\/\S+$/i'],
                'email' => ['nullable', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-]{5,30}$/'],
                'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
                'toggle' => ['nullable', 'boolean'],
            };

            if ($spec['i18n']) {
                $rules["{$field}.en"] = $base;
                $rules["{$field}.ar"] = $base;
            } else {
                $rules[$field] = $base;
            }
        }

        return $rules;
    }
}
