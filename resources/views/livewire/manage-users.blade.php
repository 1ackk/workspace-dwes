{{-- Usuarios y roles (Livewire): recepción consulta; el administrador crea, edita, da de baja y recupera. --}}
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold">{{ __('Usuarios') }}</h1>

        @if ($canManage && ! $showForm)
            <button type="button" wire:click="create" class="cursor-pointer rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">{{ __('Nuevo usuario') }}</button>
        @endif
    </div>

    @if ($notice)
        <p role="status" class="text-sm text-green-700">{{ $notice }}</p>
    @endif

    @if ($problem)
        <p role="alert" class="text-sm text-red-700">{{ $problem }}</p>
    @endif

    @if ($showForm)
        <form wire:submit="save" class="flex flex-col gap-4 rounded-md border border-gray-200 bg-white p-4 sm:max-w-xl">
            <h2 class="text-lg font-semibold">{{ $editingId === null ? __('Nuevo usuario') : __('Editar usuario') }}</h2>

            <x-form.input name="name" :label="__('Nombre')" wire:model.blur="name" required autocomplete="off" />
            <x-form.input name="email" type="email" :label="__('Correo electrónico')" wire:model.blur="email" required autocomplete="off" />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="role" :label="__('Rol')" :options="$roles" :placeholder="__('Elige un rol')" wire:model="role" required />
                <x-form.select name="locale" :label="__('Idioma')" :options="$locales" :placeholder="false" wire:model="locale" required />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input name="password" type="password" :label="$editingId === null ? __('Contraseña') : __('Contraseña nueva (vacía = no cambia)')" wire:model="password" :required="$editingId === null" autocomplete="new-password" />
                <x-form.input name="passwordConfirmation" type="password" :label="__('Confirmar contraseña')" wire:model="passwordConfirmation" :required="$editingId === null" autocomplete="new-password" />
            </div>

            <div class="flex items-center gap-4">
                <button type="submit" wire:loading.attr="disabled" wire:target="save" class="cursor-pointer rounded-md bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50">
                    <span wire:loading.remove wire:target="save">{{ $editingId === null ? __('Crear usuario') : __('Guardar cambios') }}</span>
                    <span wire:loading wire:target="save">{{ __('Guardando…') }}</span>
                </button>
                <button type="button" wire:click="closeForm" class="cursor-pointer text-sm underline">{{ __('Cancelar') }}</button>
            </div>
        </form>
    @endif

    <div class="flex flex-wrap items-end gap-4">
        <x-form.input name="search" type="search" :label="__('Buscar por nombre o correo')" wire:model.live.debounce.300ms="search" />
        <x-form.select name="roleFilter" :label="__('Rol')" :options="$roles" :placeholder="__('Todos')" wire:model.live="roleFilter" />
        <div class="py-2">
            <x-form.checkbox name="trashed" :label="__('Ver los dados de baja')" wire:model.live="trashed" />
        </div>
        <p wire:loading.delay wire:target="search, roleFilter, trashed, gotoPage, nextPage, previousPage" role="status" class="py-2 text-sm text-gray-600">{{ __('Cargando…') }}</p>
    </div>

    @if ($this->users->isEmpty())
        <p class="text-gray-700">{{ __('No hay usuarios que mostrar.') }}</p>
    @else
        <table class="w-full bg-white text-left text-sm">
            <thead class="border-b border-gray-200">
                <tr>
                    <th class="p-3 font-medium">{{ __('Nombre') }}</th>
                    <th class="p-3 font-medium">{{ __('Correo electrónico') }}</th>
                    <th class="p-3 font-medium">{{ __('Rol') }}</th>
                    <th class="p-3 font-medium">{{ __('Idioma') }}</th>
                    <th class="p-3 font-medium">{{ $trashed ? __('Baja') : __('Alta') }}</th>
                    @if ($canManage)
                        <th class="p-3"><span class="sr-only">{{ __('Acciones') }}</span></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($this->users as $user)
                    <tr wire:key="user-{{ $user->id }}" class="border-b border-gray-100">
                        <td class="p-3">{{ $user->name }}</td>
                        <td class="p-3">{{ $user->email }}</td>
                        <td class="p-3">{{ $user->roles->map(fn ($role) => $roles[$role->name] ?? $role->name)->join(', ') ?: '—' }}</td>
                        <td class="p-3 uppercase">{{ $user->locale }}</td>
                        <td class="p-3">{{ ($trashed ? $user->deleted_at : $user->created_at)?->format('d/m/Y') ?? '—' }}</td>
                        @if ($canManage)
                            <td class="flex gap-3 p-3">
                                @if ($user->trashed())
                                    <button type="button" wire:click="restore({{ $user->id }})" class="cursor-pointer underline">{{ __('Recuperar') }}</button>
                                @else
                                    <button type="button" wire:click="edit({{ $user->id }})" class="cursor-pointer underline">{{ __('Editar') }}</button>
                                    @unless ($user->is(auth()->user()))
                                        <button
                                            type="button"
                                            wire:click="delete({{ $user->id }})"
                                            wire:confirm="{{ __('¿Dar de baja a «:name»? No podrá entrar, pero se conserva su historial y se puede recuperar.', ['name' => $user->name]) }}"
                                            class="cursor-pointer text-red-700 underline"
                                        >{{ __('Dar de baja') }}</button>
                                    @endunless
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{ $this->users->links() }}
    @endif
</div>
