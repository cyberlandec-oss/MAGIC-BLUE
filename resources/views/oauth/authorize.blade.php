@php /** @var \Laravel\Passport\Client $client */ @endphp
@php /** @var \Illuminate\Support\Collection $workspaces */ @endphp
@php
    $host = parse_url((string) $request->query('redirect_uri'), PHP_URL_HOST);
    $host = in_array($host, [null, false, 'localhost', '127.0.0.1'], true) ? __('an app on your device') : $host;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Connect :client', ['client' => $client->name]) }} · {{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon-32x32.png" type="image/png" sizes="32x32">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png" sizes="180x180">
    <link rel="manifest" href="/site.webmanifest">
    <style>
        :root { color-scheme: light dark; --bg: #f8fafc; --card: #fff; --text: #0f172a; --muted: #55617a; --line: #d9e0ea; --brand: #2563eb; --soft: #eff4ff; }
        @media (prefers-color-scheme: dark) { :root { --bg: #0b0f17; --card: #141a24; --text: #f1f5f9; --muted: #a3afc2; --line: #2c3647; --brand: #3b74f0; --soft: #17233d; } }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px 16px; background: var(--bg); color: var(--text); font: 15px/1.5 system-ui, sans-serif; }
        main { width: 100%; max-width: 460px; padding: 28px; background: var(--card); border: 1px solid var(--line); border-radius: 16px; }
        h1 { margin: 0 0 8px; font-size: 21px; line-height: 1.3; overflow-wrap: anywhere; }
        p { margin: 0 0 16px; color: var(--muted); overflow-wrap: anywhere; }
        .label, legend { display: block; margin: 0 0 6px; padding: 0; font-weight: 600; }
        select { width: 100%; margin-bottom: 20px; padding: 10px 12px; font: inherit; color: inherit; background: var(--card); border: 1px solid var(--line); border-radius: 10px; }
        fieldset { margin: 0 0 16px; padding: 0; border: 0; }
        .option { display: flex; gap: 10px; margin-top: 8px; padding: 12px; border: 1px solid var(--line); border-radius: 10px; cursor: pointer; }
        .option:has(input:checked) { border-color: var(--brand); background: var(--soft); }
        .option input { margin: 4px 0 0; accent-color: var(--brand); }
        .option span { display: block; color: var(--muted); font-size: 13px; }
        .note { font-size: 13px; }
        button { width: 100%; padding: 11px; font: inherit; font-weight: 600; border-radius: 10px; border: 1px solid var(--line); background: transparent; color: inherit; cursor: pointer; }
        button.primary { margin-bottom: 10px; color: #fff; background: var(--brand); border-color: var(--brand); }
        :focus-visible { outline: 2px solid var(--brand); outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <h1>{{ __('Connect :client to :app', ['client' => $client->name, 'app' => config('app.name')]) }}</h1>
    <p>{{ __('This app will act in your name. The access is sent to :host. Continue only if you started this connection.', ['host' => $host]) }}</p>

    <form method="POST" action="{{ route('passport.authorizations.approve') }}">
        @csrf
        <input type="hidden" name="auth_token" value="{{ $authToken }}">
        <input type="hidden" name="client_id" value="{{ $client->getKey() }}">

        <label class="label" for="workspace_id">{{ __('Workspace') }}</label>
        <select name="workspace_id" id="workspace_id" required>
            @foreach ($workspaces as $workspace)
                <option value="{{ $workspace->id }}" @selected($workspace->id === $user->current_workspace_id)>{{ $workspace->name }}</option>
            @endforeach
        </select>

        <fieldset>
            <legend>{{ __('What it may do') }}</legend>
            @foreach (\App\Enums\McpAccess::cases() as $access)
                <label class="option">
                    <input type="radio" name="access" value="{{ $access->value }}" @checked($access === \App\Enums\McpAccess::Draft)>
                    <div>{{ $access->label() }}<span>{{ $access->description() }}</span></div>
                </label>
            @endforeach
        </fieldset>

        <p class="note">{{ __('What it reads, including messages and lead contact details, is sent to the company behind the assistant. You can change this or disconnect it under Settings > AI assistants.') }}</p>

        <button class="primary" type="submit">{{ __('Connect') }}</button>
    </form>

    <form method="POST" action="{{ route('passport.authorizations.deny') }}">
        @csrf
        @method('DELETE')
        <input type="hidden" name="auth_token" value="{{ $authToken }}">
        <input type="hidden" name="client_id" value="{{ $client->getKey() }}">

        <button type="submit">{{ __('Cancel') }}</button>
    </form>
</main>
</body>
</html>
