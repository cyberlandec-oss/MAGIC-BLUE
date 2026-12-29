<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @if (\App\Support\LegalDetails::isDraft())
            <meta name="robots" content="noindex">
        @endif
        <title>@yield('title') - {{ config('app.name') }}</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @fonts
        @vite(['resources/css/app.css'])
    </head>
    <body class="bg-background font-sans text-foreground antialiased">
        <main class="mx-auto max-w-2xl px-6 py-12 text-[15px] leading-relaxed [&_a]:text-primary [&_a]:underline [&_h2]:mt-8 [&_h2]:mb-2 [&_h2]:text-lg [&_h2]:font-semibold [&_li]:mt-1 [&_p]:mt-3 [&_ul]:mt-3 [&_ul]:list-disc [&_ul]:pl-5">
            <a href="{{ route('home') }}" class="font-semibold">{{ config('app.name') }}</a>

            @if (\App\Support\LegalDetails::isDraft())
                <div role="note" class="mt-6 rounded-md border border-warning p-3 text-sm">
                    <strong>Borrador.</strong> Este texto está pendiente de completar y de revisión legal.
                </div>
            @endif

            <h1 class="mt-6 text-2xl font-semibold tracking-tight">@yield('title')</h1>
            <p class="text-sm text-muted-foreground">En vigor desde: {{ \App\Support\LegalDetails::get('effective_date') }}</p>

            @yield('content')

            <h2>Contacto</h2>
            <p>
                {{ \App\Support\LegalDetails::get('company') }}, identificación fiscal
                {{ \App\Support\LegalDetails::get('tax_id') }}, con domicilio en
                {{ \App\Support\LegalDetails::get('address') }}, {{ \App\Support\LegalDetails::get('country') }}.
                Correo: {{ \App\Support\LegalDetails::get('email') }}.
            </p>

            <nav class="mt-10 flex flex-wrap gap-4 border-t pt-4 text-sm" aria-label="Información legal">
                <a href="{{ route('legal.terms') }}">Términos</a>
                <a href="{{ route('legal.privacy') }}">Privacidad</a>
                <a href="{{ route('legal.data-deletion') }}">Eliminar mis datos</a>
            </nav>
        </main>
    </body>
</html>
