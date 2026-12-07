{{-- IP bloqueada (Sistema → Seguridad). Página suelta: se muestra antes de
     iniciar la sesión, así que no usa auth() ni el layout de la app. --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Acceso bloqueado</title>
    <link rel="icon" type="image/png" href="{{ asset(config('brand.logo_sm')) }}">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
</head>
<body class="bg-light">
<main class="d-flex align-items-center justify-content-center p-3" style="min-height:100vh">
    <div class="card border-0 shadow-sm text-center" style="max-width:440px">
        <div class="card-body p-4">
            <div class="display-5 text-danger mb-2"><i class="bi bi-shield-lock"></i></div>
            <h1 class="h4 fw-bold mb-2">Acceso bloqueado</h1>
            <p class="text-muted mb-0">{{ $message }}</p>
        </div>
    </div>
</main>
</body>
</html>
