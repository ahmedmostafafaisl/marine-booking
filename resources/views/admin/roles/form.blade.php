@extends('admin.layout')

@section('title', __('admin.roles.title'))
@section('page_title', $role ? __('admin.roles.edit_title') : __('admin.roles.add_title'))

@section('content')
    @php $system = $role && in_array($role->name, \App\Policies\RolePolicy::SYSTEM_ROLES, true); @endphp
    <form method="POST" action="{{ $role ? route('admin.roles.update', $role) : route('admin.roles.store') }}" class="bg-white rounded-xl border border-slate-200 p-6 max-w-4xl space-y-5">
        @csrf
        @if ($role) @method('PUT') @endif

        @if ($system)
            <div><p class="text-sm text-slate-600 mb-1">{{ __('admin.roles.name') }}</p><p class="font-mono text-sm">{{ $role->name }}</p><p class="text-xs text-slate-400 mt-1">{{ __('admin.roles.system_name_hint') }}</p></div>
        @else
            <x-admin.field name="name" :label="__('admin.roles.name')" :value="old('name', $role?->name)" required />
            <p class="text-xs text-slate-400 -mt-3">{{ __('admin.roles.name_hint') }}</p>
        @endif

        <div>
            <p class="font-medium text-slate-700 mb-2">{{ __('admin.roles.permissions') }}</p>
            @error('permissions.*') <p class="text-xs text-red-600 mb-2">{{ $message }}</p> @enderror
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach ($groups as $area => $permissions)
                    <fieldset class="border border-slate-200 rounded-lg p-3">
                        <legend class="px-1 text-xs font-semibold uppercase text-slate-500">{{ str_replace('_', ' ', $area) }}</legend>
                        @foreach ($permissions as $permission)
                            <label class="flex items-center gap-2 text-sm py-0.5">
                                <input type="checkbox" name="permissions[]" value="{{ $permission->name }}" @checked(in_array($permission->name, old('permissions', $granted), true))>
                                <span class="font-mono text-xs">{{ $permission->name }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
            </div>
            <p class="text-xs text-slate-400 mt-2">{{ __('admin.roles.reserved_hint') }}</p>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="bg-slate-800 text-white rounded-lg px-4 py-2 text-sm">{{ __('admin.roles.save') }}</button>
            <a href="{{ route('admin.roles.index') }}" class="px-4 py-2 text-sm text-slate-500">{{ __('admin.roles.cancel') }}</a>
        </div>
    </form>
@endsection
