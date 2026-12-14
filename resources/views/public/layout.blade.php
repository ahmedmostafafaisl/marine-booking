<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $site->t('header.brand_name'))</title>
    <meta name="description" content="@yield('meta_description', __('public.meta.default_description'))">
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    @include('admin.partials.theme-vars')
</head>

<body class="bg-[var(--brand-page-bg)] text-[var(--brand-ink)] antialiased">
    <header class="bg-white border-b border-slate-200 sticky top-0 z-20">
        <div class="max-w-6xl mx-auto px-6 py-4 flex items-center justify-between gap-6">
            <a href="{{ route('public.home') }}" class="text-lg font-semibold text-[var(--brand-primary)] shrink-0">
                @if ($site->get('header.logo'))
                    <img src="{{ $site->get('header.logo') }}" alt="{{ $site->t('header.brand_name') }}" class="h-8">
                @else
                    {{ $site->t('header.brand_name') }}
                @endif
            </a>

            <nav class="hidden md:flex items-center gap-6 text-sm text-slate-600">
                <a href="{{ route('public.activities.index') }}"
                    class="hover:text-[var(--brand-accent)]">{{ $site->t('header.nav_explore') }}</a>

                {{-- Native <details>/<summary> dropdown — no JS dependency needed. --}}
                        <details class="relative">
                            <summary
                                class="list-none cursor-pointer hover:text-[var(--brand-accent)] flex items-center gap-1">
                                {{ $site->t('header.nav_categories') }}
                                <span class="text-[10px]">▾</span>
                            </summary>
                            <div
                                class="absolute {{ app()->getLocale() === 'ar' ? 'right-0' : 'left-0' }} mt-2 bg-white border border-slate-200 rounded-lg shadow-lg py-2 min-w-[180px]">
                                @forelse ($categories ?? [] as $navCategory)
                                    <a href="{{ route('public.categories.show', $navCategory) }}"
                                        class="block px-4 py-2 text-sm text-slate-600 hover:bg-slate-50 hover:text-[var(--brand-accent)]">
                                        {{ $navCategory->name }}
                                    </a>
                                @empty
                                    <span
                                        class="block px-4 py-2 text-sm text-slate-400">{{ __('public.home.no_categories') }}</span>
                                @endforelse
                            </div>
                        </details>

                        <a href="{{ route('public.about') }}"
                            class="hover:text-[var(--brand-accent)]">{{ $site->t('header.nav_about') }}</a>
            </nav>

            <div class="flex items-center gap-4 text-sm">
                @if ($site->get('header.show_language_switcher'))
                <div class="flex items-center gap-2 text-xs">
                    @foreach (['en' => 'EN', 'ar' => 'AR'] as $localeCode => $label)
                        <a href="{{ route('public.locale.switch', $localeCode) }}"
                            class="{{ app()->getLocale() === $localeCode ? 'font-semibold text-[var(--brand-accent)]' : 'text-slate-400' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
                @endif

                <a href="{{ $site->t('header.cta_url') }}"
                    class="bg-[var(--brand-accent)] text-white rounded-lg px-4 py-2 text-sm font-medium whitespace-nowrap">
                    {{ $site->t('header.cta_label') }}
                </a>
            </div>
        </div>
    </header>

    <main>
        @yield('content')
    </main>

    <footer class="bg-[var(--brand-primary)] text-slate-300">
        <div class="max-w-6xl mx-auto px-6 py-12 grid grid-cols-2 md:grid-cols-5 gap-8 text-sm">
            <div class="col-span-2 md:col-span-1">
                <p class="font-semibold text-white mb-2">{{ $site->t('header.brand_name') }}</p>
                <p class="text-slate-400 text-xs">{{ $site->t('footer.tagline') }}</p>
                @if ($site->t('chat.paragraph'))
                    <p id="chat" class="text-slate-300 text-xs mt-3 whitespace-pre-line">{{ $site->t('chat.paragraph') }}</p>
                @endif
            </div>

            <div>
                <p class="font-medium text-white mb-3">{{ $site->t('footer.categories_heading') }}</p>
                <ul class="space-y-2">
                    @foreach (($categories ?? [])->take(6) as $footerCategory)
                        <li><a href="{{ route('public.categories.show', $footerCategory) }}"
                                class="hover:text-white">{{ $footerCategory->name }}</a></li>
                    @endforeach
                </ul>
            </div>

            <div>
                <p class="font-medium text-white mb-3">{{ $site->t('footer.explore_heading') }}</p>
                <ul class="space-y-2">
                    <li><a href="{{ route('public.activities.index') }}"
                            class="hover:text-white">{{ __('public.nav.explore') }}</a></li>
                    <li><a href="{{ route('public.activities.index', ['sort' => 'rating']) }}"
                            class="hover:text-white">{{ __('public.home.top_rated_title') }}</a></li>
                </ul>
            </div>

            <div>
                <p class="font-medium text-white mb-3">{{ $site->t('footer.company_heading') }}</p>
                <ul class="space-y-2">
                    <li><a href="{{ route('public.about') }}" class="hover:text-white">{{ __('public.nav.about') }}</a>
                    </li>
                    <li><a href="{{ $site->t('footer.support_url') ?: '#' }}" class="hover:text-white">{{ $site->t('footer.support_label') }}</a></li>
                    <li><a href="{{ $site->t('footer.privacy_url') ?: '#' }}" class="hover:text-white">{{ $site->t('footer.privacy_label') }}</a></li>
                </ul>
            </div>

            <div>
                @php
                    $socials = collect(['instagram' => 'Instagram', 'facebook' => 'Facebook', 'x' => 'X', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'snapchat' => 'Snapchat', 'linkedin' => 'LinkedIn'])
                        ->map(fn ($label, $key) => [$label, $site->t('social.' . $key)])->filter(fn ($v) => $v[1]);
                    $hasContact = $site->t('contact.email') || $site->t('contact.phone') || $site->t('contact.whatsapp') || $site->t('contact.address') || $site->t('contact.working_hours');
                @endphp
                @if ($hasContact)
                    <p class="font-medium text-white mb-3">{{ $site->t('contact.heading') }}</p>
                    <ul class="space-y-1 mb-4 text-xs">
                        @if ($site->t('contact.email'))<li><a href="mailto:{{ $site->t('contact.email') }}" class="hover:text-white">{{ $site->t('contact.email') }}</a></li>@endif
                        @if ($site->t('contact.phone'))<li><a href="tel:{{ preg_replace('/[^+\d]/', '', $site->t('contact.phone')) }}" class="hover:text-white" dir="ltr">{{ $site->t('contact.phone') }}</a></li>@endif
                        @if ($site->t('contact.whatsapp'))<li><a href="https://wa.me/{{ preg_replace('/\D/', '', $site->t('contact.whatsapp')) }}" rel="noopener" class="hover:text-white" dir="ltr">WhatsApp: {{ $site->t('contact.whatsapp') }}</a></li>@endif
                        @if ($site->t('contact.address'))<li class="whitespace-pre-line">{{ $site->t('contact.address') }}</li>@endif
                        @if ($site->t('contact.working_hours'))<li class="whitespace-pre-line">{{ $site->t('contact.working_hours') }}</li>@endif
                    </ul>
                @endif
                @if ($socials->isNotEmpty())
                    <p class="font-medium text-white mb-3">{{ $site->t('footer.follow_heading') }}</p>
                    <ul class="space-y-1">
                        @foreach ($socials as $key => [$label, $url])
                            <li><a href="{{ $url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $label }}" class="hover:text-white">{{ $label }}</a></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        <div class="border-t border-white/10">
            <div class="max-w-6xl mx-auto px-6 py-4 text-xs text-slate-500">
                &copy; {{ now()->year }} {{ $site->t('header.brand_name') }}. {{ $site->t('footer.rights') }}
            </div>
        </div>
    </footer>
</body>

</html>
