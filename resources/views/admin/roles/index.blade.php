@extends('admin.layout')

@section('title', __('admin.roles.title'))
@section('page_title', __('admin.roles.title'))

@section('content')
    <div class="flex items-start justify-between gap-4 mb-4">
        <p class="text-sm text-slate-500 max-w-2xl">{{ __('admin.roles.intro') }}</p>
        <div class="flex gap-2">
            <x-admin.button pill variant="neutral" href="{{ route('admin.permissions.index') }}">{{ __('admin.roles.permissions_overview') }}</x-admin.button>
            @can('create', \Spatie\Permission\Models\Role::class)
                <x-admin.button pill variant="info" href="{{ route('admin.roles.create') }}">{{ __('admin.roles.add') }}</x-admin.button>
            @endcan
        </div>
    </div>

    @unless (auth()->user()->hasRole('super_admin'))
        <p class="mb-3 text-sm text-amber-700">{{ __('admin.roles.read_only') }}</p>
    @endunless

    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-slate-400 border-b border-slate-100 bg-slate-50 text-start">
                    <th class="py-2.5 px-4 font-medium text-start">{{ __('admin.roles.name') }}</th>
                    <th class="py-2.5 px-4 font-medium text-start">{{ __('admin.roles.permissions') }}</th>
                    <th class="py-2.5 px-4 font-medium text-start">{{ __('admin.roles.users') }}</th>
                    <th class="py-2.5 px-4 font-medium text-end">{{ __('admin.roles.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($roles as $role)
                    <tr class="border-b border-slate-50">
                        <td class="py-2.5 px-4 font-mono text-xs">{{ $role->name }}
                            @if (in_array($role->name, \App\Policies\RolePolicy::SYSTEM_ROLES, true))
                                <span class="ms-2 text-[10px] bg-slate-100 text-slate-500 rounded px-1.5 py-0.5">{{ __('admin.roles.system') }}</span>
                            @endif
                        </td>
                        <td class="py-2.5 px-4 text-slate-500">{{ $role->name === 'super_admin' ? __('admin.roles.all') : $role->permissions_count }}</td>
                        <td class="py-2.5 px-4 text-slate-500">{{ $role->users_count }}</td>
                        <td class="py-2.5 px-4">
                            <div class="flex justify-end gap-2">
                                @can('update', $role)
                                    <x-admin.button pill variant="info" icon="edit" href="{{ route('admin.roles.edit', $role) }}">{{ __('admin.roles.edit') }}</x-admin.button>
                                @endcan
                                @can('delete', $role)
                                    <x-admin.confirm-form :action="route('admin.roles.destroy', $role)" method="DELETE" :confirm="__('admin.roles.confirm_delete')" variant="danger" icon="trash">{{ __('admin.roles.delete') }}</x-admin.confirm-form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
