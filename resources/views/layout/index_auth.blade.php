<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title') | {{config('services.webenv.app_name')}}</title>

  <!-- Bootstrap 5.3.0 -->
  <link rel="stylesheet" href="{{ asset('assets') }}/vendor/bootstrap/css/bootstrap.min.css">
  <!-- Font Awesome -->
  <link rel="stylesheet" href="{{ asset('assets') }}/plugins/fontawesome-free/css/all.min.css">
  <!-- Shell (login-page, login-box, login-card-body) -->
  <link rel="stylesheet" href="{{ asset('assets') }}/css/sip-shell.css?v={{ @filemtime(public_path('assets/css/sip-shell.css')) ?: '1' }}">
  @include('partials.typography')
  @yield('style')
</head>
<body class="login-page">
<a class="sip-skip-link" href="#main-content">Lewati ke konten</a>
<main id="main-content" class="login-box" tabindex="-1">
  <h1 class="login-logo">
    <a href="{{route('login')}}">{{config('services.webenv.app_name')}}</a>
  </h1>
    @yield('content')
</main>
<!-- /.login-box -->

<!-- Bootstrap 5.3.0 -->
<script src="{{ asset('assets') }}/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script>
  function togglePassword(inputId, iconId) {
    const passwordInput = document.getElementById(inputId);
    const toggleIcon = document.getElementById(iconId);

    if (passwordInput.type === 'password') {
      passwordInput.type = 'text';
      toggleIcon.classList.remove('fa-eye');
      toggleIcon.classList.add('fa-eye-slash');
    } else {
      passwordInput.type = 'password';
      toggleIcon.classList.remove('fa-eye-slash');
      toggleIcon.classList.add('fa-eye');
    }
  }
</script>
@yield('script')
</body>
</html>
