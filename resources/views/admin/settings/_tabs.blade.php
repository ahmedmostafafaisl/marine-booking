{{-- The tabs of Settings: every website group, then Fees. $groups = the group names, $active = the one shown ('fees' for the Fees tab). --}}
<div class="flex flex-wrap gap-2 mb-5">
    @foreach ($groups as $g)
        <a href="{{ route('admin.settings.show', $g) }}"
            class="px-3 py-1.5 rounded-lg text-sm border {{ $g === $active ? 'bg-slate-800 text-white border-slate-800' : 'bg-white text-slate-600 border-slate-200 hover:border-slate-400' }}">{{ __('admin.settings.groups.' . $g) }}</a>
    @endforeach
    <a href="{{ route('admin.fees.edit') }}"
        class="px-3 py-1.5 rounded-lg text-sm border {{ $active === 'fees' ? 'bg-slate-800 text-white border-slate-800' : 'bg-white text-slate-600 border-slate-200 hover:border-slate-400' }}">{{ __('admin.settings.groups.fees') }}</a>
</div>
