@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ? $title.' - ' : '' }}{{ config('app.name') }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @livewireStyles
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="flex min-h-screen flex-col bg-gray-50 font-sans text-gray-900 antialiased">
        <header class="border-b border-gray-200 bg-white">
            <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-4">
                <a href="{{ route('home') }}" class="text-lg font-semibold">{{ config('app.name') }}</a>

                <nav class="flex items-center gap-4 text-sm">
                    @auth
                        <a href="{{ route('dashboard') }}" class="hover:underline">{{ __('Panel') }}</a>
                        @can('create', \App\Models\Booking::class)
                            <a href="{{ route('calendar') }}" class="hover:underline">{{ __('Reservar') }}</a>
                        @endcan
                        <a href="{{ route('my-bookings.index') }}" class="hover:underline">{{ __('Mis reservas') }}</a>
                        @can('create', \App\Models\Incident::class)
                            <a href="{{ route('incidents.index') }}" class="hover:underline">{{ __('Incidencias') }}</a>
                        @endcan
                        <a href="{{ route('account.notifications.edit') }}" class="hover:underline">{{ __('Notificaciones') }}</a>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="cursor-pointer hover:underline">{{ __('Cerrar sesión') }}</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="hover:underline">{{ __('Iniciar sesión') }}</a>
                        <a href="{{ route('register') }}" class="hover:underline">{{ __('Crear cuenta') }}</a>
                    @endauth

                    {{-- Selector de idioma: un botón por idioma; el actual va marcado. locale.js lo cambia sin
                         recargar (A6); sin JavaScript se envía como cualquier formulario. --}}
                    <form method="POST" action="{{ route('locale.update') }}" data-locale-form class="flex items-center gap-1 border-l border-gray-200 pl-4" aria-label="{{ __('Idioma') }}">
                        @csrf
                        @foreach (config('app.available_locales') as $code => $language)
                            <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" title="{{ $language }}"
                                @class(['cursor-pointer rounded px-1.5 py-0.5 uppercase', 'bg-gray-900 text-white' => app()->getLocale() === $code, 'hover:underline' => app()->getLocale() !== $code])
                                @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $code }}</button>
                        @endforeach
                    </form>
                </nav>
            </div>
        </header>

        <main class="mx-auto w-full max-w-5xl flex-1 px-4 py-8">
            {{ $slot }}
        </main>

        {{-- En todas las páginas, también las que no tienen componentes Livewire: locale.js los usa. --}}
        @livewireScripts
    </body>
</html>
