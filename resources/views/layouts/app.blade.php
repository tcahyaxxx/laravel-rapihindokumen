
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('title', 'RapihinDokumen')</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <style>
        body {
            background: #f5f8ff;
            font-family: Arial, sans-serif;
            color: #172554;
        }

        .navbar {
            background: white;
            border-bottom: 1px solid #e5eaf3;
        }

        .brand {
            font-weight: 800;
            color: #2563eb;
            font-size: 22px;
        }

        .main-card {
            background: white;
            border: 1px solid #e5eaf3;
            border-radius: 18px;
            padding: 28px;
            box-shadow: 0 8px 30px rgba(30,64,175,.04);
        }

        .btn-primary {
            background: #2563eb;
            border-color: #2563eb;
            border-radius: 10px;
            padding: 11px 22px;
        }

        .upload-area {
            border: 2px dashed #93b4f5;
            border-radius: 15px;
            background: #f8faff;
            padding: 35px 15px;
            text-align: center;
        }

        .upload-icon {
            font-size: 42px;
            color: #2563eb;
        }

        .form-control, .form-select {
            border-radius: 10px;
            padding: 11px;
        }
    </style>
</head>

<body>

<nav class="navbar navbar-expand-lg sticky-top">
    <div class="container">
        <a class="navbar-brand brand" href="/">
            RapihinDokumen
        </a>

        <span class="text-secondary small">
            Document Formatter
        </span>
    </div>
</nav>

<main class="container py-5">
    @yield('content')
</main>

<footer class="text-center text-secondary py-4">
    <small>© 2026 RapihinDokumen. All rights reserved.</small>
</footer>

</body>
</html>
