<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">

    <title>{{config('services.webenv.app_name')}}</title>
    <meta content="" name="description">
    <meta content="" name="keywords">
    @include('partials.style')
    @yield('style')
</head>

<body>
    <a class="sip-skip-link" href="#main-content">Lewati ke konten</a>
    <main id="main-content" tabindex="-1">
    @yield('content')
    </main>

    @yield('script')
</body>

</html>
