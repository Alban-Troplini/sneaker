{{-- Si vede anche con il database spento: non deve leggere niente. La lingua arriva dal cookie. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ __('Qualcosa non ha funzionato') }}</title>
        @vite(['resources/css/app.css'])
    </head>
    <body class="font-sans antialiased">
        <main class="mx-auto flex min-h-svh max-w-md flex-col justify-center gap-4 p-6">
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('Qualcosa non ha funzionato') }}</h1>
            <p>{{ __('Aspetta un minuto e riprova: se il server si sta riavviando, torna da solo.') }}</p>
            <p>{{ __('Se stavi incassando, prima di rifare la vendita guarda in Vendite se è già registrata.') }}</p>
            <p class="text-sm text-muted-foreground">{{ __('Se succede ancora, avvisa l\'amministratore.') }}</p>
            <a href="/" class="inline-flex h-11 items-center justify-center rounded-md bg-primary px-4 font-medium text-primary-foreground">{{ __('Riprova') }}</a>
        </main>
    </body>
</html>
