{{--
    Bare shell used only when LibreNMS's own layout is not available, which is
    the case in the standalone Testbench suite. It exists so every page can be
    route-tested without a LibreNMS installation.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'NetBox Context')</title>
</head>
<body>
@yield('content')
</body>
</html>
