@props(['title' => null])
<!DOCTYPE html>
<html lang="id" class="h-full">
    <head>
        @include('partials.head')
    </head>
    <body class="h-full bg-hutan text-santan antialiased">
        <x-offline-banner class="fixed inset-x-3 top-3 z-50 mx-auto max-w-lg" />
        {{ $slot }}
        @fluxScripts
    </body>
</html>
