@extends('admin.layout')

@section('title', __('admin.settings.title'))
@section('page_title', __('admin.settings.title'))

@section('content')
    @php $canEdit = auth()->user()->can('settings.update'); @endphp

    @include('admin.settings._tabs', ['groups' => $groups, 'active' => 'fees'])

    <p class="text-sm text-slate-500 max-w-3xl mb-4">{{ __('admin.settings.fees.intro') }}</p>

    <form method="POST" action="{{ route('admin.fees.update') }}" class="bg-white rounded-xl border border-slate-200 p-6 max-w-4xl space-y-5">
        @csrf
        @method('PUT')

        <div>
            <label class="block font-medium mb-1 text-slate-700" for="customer_service_fee_percent">{{ __('admin.settings.fees.service_fee_percent') }}</label>
            <div class="flex items-center gap-2">
                <input id="customer_service_fee_percent" type="text" inputmode="decimal" name="customer_service_fee_percent" dir="ltr" value="{{ old('customer_service_fee_percent', $stored) }}"
                    placeholder="{{ $envValue }}" @disabled(! $canEdit) class="w-40 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <span class="text-sm text-slate-500">%</span>
            </div>
            @error('customer_service_fee_percent') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            <p class="text-xs text-slate-400 mt-2">{{ __('admin.settings.fees.hint', ['env' => $envValue]) }}</p>
            <p class="text-sm text-slate-600 mt-3">{{ __('admin.settings.fees.in_force', ['percent' => $current, 'example' => rtrim(rtrim(number_format(1000 * $current / 100, 2, '.', ''), '0'), '.')]) }}</p>
        </div>

        @if ($canEdit)
            <button type="submit" class="bg-slate-800 text-white rounded-lg px-4 py-2 text-sm">{{ __('admin.settings.save') }}</button>
        @endif
    </form>
@endsection
