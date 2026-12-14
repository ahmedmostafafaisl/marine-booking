@extends('admin.layout')

@section('title', __('admin.roles.permissions_overview'))
@section('page_title', __('admin.roles.permissions_overview'))

@section('content')
    <p class="text-sm text-slate-500 max-w-2xl mb-4">{{ __('admin.roles.permissions_intro') }}</p>

    <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-slate-400 border-b border-slate-100 bg-slate-50">
                    <th class="py-2.5 px-4 font-medium text-start">{{ __('admin.roles.permission') }}</th>
                    @foreach ($roles->reject(fn ($r) => in_array($r->name, \App\Policies\RolePolicy::APP_ROLES, true)) as $role)
                        <th class="py-2.5 px-3 font-medium font-mono text-xs">{{ $role->name }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($groups as $area => $permissions)
                    <tr class="bg-slate-50"><td colspan="{{ $roles->count() + 1 }}" class="py-1.5 px-4 text-xs font-semibold uppercase text-slate-500">{{ str_replace('_', ' ', $area) }}</td></tr>
                    @foreach ($permissions as $permission)
                        <tr class="border-b border-slate-50">
                            <td class="py-1.5 px-4 font-mono text-xs">{{ $permission->name }}</td>
                            @foreach ($roles->reject(fn ($r) => in_array($r->name, \App\Policies\RolePolicy::APP_ROLES, true)) as $role)
                                <td class="py-1.5 px-3 text-center">{!! $role->permissions->contains('name', $permission->name) ? '<span class="text-emerald-600">&#10003;</span>' : '<span class="text-slate-300">&ndash;</span>' !!}</td>
                            @endforeach
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
