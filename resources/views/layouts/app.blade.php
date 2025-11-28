<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>CV Formatter Studio</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800">
<div class="min-h-screen">
    <header class="bg-white shadow">
        <div class="max-w-5xl mx-auto px-6 py-4 flex items-center justify-between">
            <a href="{{ route('cv.form') }}" class="text-xl font-semibold text-slate-900 hover:text-slate-700 transition">
                CV Formatter
            </a>
        
        </div>
    </header>
    <main class="max-w-5xl mx-auto px-6 py-8">
        @yield('content')
    </main>
    <footer class="border-t bg-white">
        <div class="max-w-5xl mx-auto px-6 py-4 text-sm text-slate-500">
            &copy; {{ date('Y') }} — Coded with ❤️ to Arthur Chamoun
        </div>
    </footer>
</div>
</body>
</html>
