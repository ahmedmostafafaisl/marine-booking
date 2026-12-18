{{--
    An English field and its Arabic twin (`name` + `name_ar`). Give at least one.
    @include('admin.partials.bilingual', ['field' => 'name', 'label' => __('admin.categories.name'), 'model' => $category ?? null, 'type' => 'input'|'textarea', 'rows' => 3, 'prefix' => ''])
    `prefix` is for a field inside a list: 'options[0]['.  The stored (raw) values are shown, never the "other language" fallback, so saving cannot copy one language into the other.
--}}
@php
    $type = $type ?? 'input';
    $rows = $rows ?? 3;
    $prefix = $prefix ?? '';
    $suffix = $suffix ?? '';
    $needsOne = $needsOne ?? true;
    $cls = 'w-full border border-slate-200 rounded-lg px-3 py-2';
@endphp
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    @foreach (['' => ['en', 'ltr'], '_ar' => ['ar', 'rtl']] as $sfx => [$lang, $dir])
        @php
            $name = $prefix.$field.$sfx.$suffix;
            $dot = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
            $value = old($dot, isset($model) && $model ? $model->getRawOriginal($field.$sfx) : null);
        @endphp
        <div>
            <label class="block font-medium mb-1 text-slate-700">
                {{ $label }} <span class="text-slate-400 font-normal">({{ __('admin.bilingual.'.$lang) }})</span>
            </label>
            @if ($type === 'textarea')
                <textarea name="{{ $name }}" rows="{{ $rows }}" dir="{{ $dir }}" lang="{{ $lang }}" class="{{ $cls }}">{{ $value }}</textarea>
            @else
                <input type="text" name="{{ $name }}" value="{{ $value }}" dir="{{ $dir }}" lang="{{ $lang }}" class="{{ $cls }}">
            @endif
            @error($dot)<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
    @endforeach
</div>
@if ($needsOne)
    <p class="text-xs text-slate-400 -mt-2">{{ __('admin.bilingual.hint') }}</p>
@endif
