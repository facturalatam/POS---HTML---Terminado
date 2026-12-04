<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Ingresar · {{ config('app.name') }}</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 font-sans text-ink">
<main class="min-h-screen grid place-items-center p-4">
  <div class="w-full max-w-sm">
    <div class="flex items-center justify-center gap-2 mb-6">
      <div class="w-10 h-10 rounded-lg bg-brand text-white grid place-items-center font-bold text-lg">F</div>
      <span class="font-extrabold text-xl whitespace-nowrap">Facturalatam <span class="text-brand">POS</span></span>
    </div>

    <form method="POST" action="{{ route('ingresar') }}" class="bg-white rounded-2xl border border-gray-200 p-6 shadow-xl space-y-4 text-sm">
      @csrf
      <div>
        <h1 class="text-lg font-bold">Ingresar</h1>
        <p class="text-gray-500">Entre con su usuario para abrir el punto de venta.</p>
      </div>

      @if ($errors->any())
        <div class="rounded-lg bg-red-50 text-red-700 p-3">
          @foreach ($errors->all() as $error)
            <p>{{ $error }}</p>
          @endforeach
        </div>
      @endif

      <label class="block">Correo
        <input name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"
          class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-brand/30">
      </label>
      <label class="block">Contraseña
        <input name="password" type="password" required autocomplete="current-password"
          class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-brand/30">
      </label>
      <label class="flex items-center gap-2 text-gray-600">
        <input name="recordar" type="checkbox" value="1" class="rounded border-gray-300"> Recordarme en este equipo
      </label>
      <button type="submit" data-enviando="Ingresando…" class="w-full py-2.5 rounded-lg bg-brand text-white font-semibold hover:bg-brand-dark disabled:opacity-40">Ingresar</button>
    </form>

    <p class="mt-6 text-center text-xs text-gray-400">Taller API DIAN 2027 · facturalatam.com</p>
  </div>
</main>
</body>
</html>
