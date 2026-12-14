<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign in — Legal Advice Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="/assets/admin.css" rel="stylesheet">
</head>
<body>
    <div class="container-fluid min-vh-100">
        <div class="row min-vh-100">
            <div class="col-lg-6 d-none d-lg-flex align-items-center justify-content-center" style="background: linear-gradient(155deg, var(--admin-navy), var(--admin-navy-3));">
                <div class="text-white px-5" style="max-width: 460px;">
                    <div class="d-flex align-items-center gap-3 mb-5">
                        <div class="brand-mark">L</div>
                        <div>
                            <h4 class="mb-0">LegalAdvice</h4>
                            <small class="text-white-50">Operations Console</small>
                        </div>
                    </div>
                    <h1 class="fw-bold display-6">Justice, operated with precision.</h1>
                    <p class="text-white-50 lead mt-3">
                        Manage lawyers, consultations, payments and platform quality from one secure workspace.
                    </p>
                    <div class="d-flex gap-4 mt-5">
                        <div>
                            <div class="fs-4 fw-bold" style="color: var(--admin-gold);">24/7</div>
                            <small class="text-white-50">Platform monitoring</small>
                        </div>
                        <div>
                            <div class="fs-4 fw-bold" style="color: var(--admin-gold);">100%</div>
                            <small class="text-white-50">Audit trail</small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6 d-flex align-items-center justify-content-center bg-white">
                <div class="w-100" style="max-width: 420px;">
                    <div class="mb-4">
                        <span class="badge badge-admin badge-warning mb-3">SECURE ACCESS</span>
                        <h2 class="page-title mb-1">Welcome back</h2>
                        <p class="page-subtitle">Sign in to continue to the admin console.</p>
                    </div>

                    @if ($errors->any())
                        <div class="alert alert-danger" role="alert">
                            <ul class="mb-0">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('admin.login.store', absolute: false) }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label" for="email">Email address</label>
                            <input id="email" name="email" type="email" class="form-control" value="{{ old('email') }}" autocomplete="username" required autofocus>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="password">Password</label>
                            <input id="password" name="password" type="password" class="form-control" autocomplete="current-password" required>
                        </div>
                        <div class="form-check mb-4">
                            <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
                            <label class="form-check-label" for="remember">Remember me</label>
                        </div>
                        <button type="submit" class="btn btn-gold w-100 py-2">
                            <i class="bi bi-box-arrow-in-right me-2"></i> Sign in
                        </button>
                    </form>

                    <p class="text-muted small text-center mt-4 mb-0">
                        Authorized staff and administrators only. All access is logged.
                    </p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
