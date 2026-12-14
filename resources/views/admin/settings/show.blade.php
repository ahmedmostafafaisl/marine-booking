@extends('admin.layout')

@section('title', __('admin.settings.title'))
@section('page_title', __('admin.settings.title'))

@section('content')
    @php $canEdit = auth()->user()->can('settings.update'); @endphp

    <div class="flex flex-wrap gap-2 mb-5">
        @foreach ($groups as $g)
            <a href="{{ route('admin.settings.show', $g) }}"
                class="px-3 py-1.5 rounded-lg text-sm border {{ $g === $group ? 'bg-slate-800 text-white border-slate-800' : 'bg-white text-slate-600 border-slate-200 hover:border-slate-400' }}">{{ __('admin.settings.groups.' . $g) }}</a>
        @endforeach
    </div>

    <p class="text-sm text-slate-500 max-w-3xl mb-4">{{ __('admin.settings.group_intro.' . $group) }}</p>

    <form method="POST" action="{{ route('admin.settings.update', $group) }}" enctype="multipart/form-data" class="bg-white rounded-xl border border-slate-200 p-6 max-w-4xl space-y-5">
        @csrf
        @method('PUT')

        @foreach ($fields as $name => $field)
            @php
                $label = \Illuminate\Support\Facades\Lang::has('admin.settings.fields.' . $name) ? __('admin.settings.fields.' . $name) : \Illuminate\Support\Str::headline($name);
                $multiline = $field['type'] === 'textarea';
            @endphp

            @if ($field['type'] === 'toggle')
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="{{ $name }}" value="1" @checked(old($name, $field['value'] === null ? $field['default'] : $field['value'] === '1')) @disabled(! $canEdit)>
                    {{ $label }}
                </label>
            @elseif ($field['type'] === 'image')
                <div>
                    <label class="block font-medium mb-1 text-slate-700" for="{{ $name }}">{{ $label }}</label>
                    @if ($field['url'])
                        <img src="{{ $field['url'] }}" alt="" class="h-16 rounded mb-2 bg-slate-100">
                        <label class="flex items-center gap-2 text-xs text-slate-500 mb-2"><input type="checkbox" name="remove_{{ $name }}" value="1"> {{ __('admin.settings.remove_image') }}</label>
                    @endif
                    <input id="{{ $name }}" type="file" name="{{ $name }}" accept="image/png,image/jpeg,image/webp" class="text-sm" @disabled(! $canEdit)>
                    @error($name) <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
            @elseif ($field['i18n'])
                <div>
                    <p class="font-medium mb-1 text-slate-700">{{ $label }}</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        @foreach (['en' => 'English', 'ar' => 'العربية'] as $l => $langName)
                            <div>
                                <label class="block text-xs text-slate-500 mb-1" for="{{ $name }}_{{ $l }}">{{ $langName }}</label>
                                @if ($multiline)
                                    <textarea id="{{ $name }}_{{ $l }}" name="{{ $name }}[{{ $l }}]" rows="3" dir="{{ $l === 'ar' ? 'rtl' : 'ltr' }}" placeholder="{{ $field['default'][$l] }}" @disabled(! $canEdit)
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old($name . '.' . $l, $field['value'][$l]) }}</textarea>
                                @else
                                    <input id="{{ $name }}_{{ $l }}" type="text" name="{{ $name }}[{{ $l }}]" dir="{{ $l === 'ar' ? 'rtl' : 'ltr' }}" value="{{ old($name . '.' . $l, $field['value'][$l]) }}" placeholder="{{ $field['default'][$l] }}" @disabled(! $canEdit)
                                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                @endif
                                @error($name . '.' . $l) <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                </div>
            @else
                <div>
                    <label class="block font-medium mb-1 text-slate-700" for="{{ $name }}">{{ $label }}</label>
                    <input id="{{ $name }}" type="text" name="{{ $name }}" dir="ltr" value="{{ old($name, $field['value']) }}" placeholder="{{ $field['default'] }}" @disabled(! $canEdit)
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @error($name) <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
            @endif
        @endforeach

        <p class="text-xs text-slate-400">{{ __('admin.settings.empty_hint') }}</p>

        @if ($canEdit)
            <button type="submit" class="bg-slate-800 text-white rounded-lg px-4 py-2 text-sm">{{ __('admin.settings.save') }}</button>
        @endif
    </form>
@endsection
