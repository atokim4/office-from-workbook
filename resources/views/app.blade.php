<!doctype html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#43281a">
@if (config('demo.on'))
    <meta name="demo-today" content="{{ config('demo.today') }}">
@endif
    <title>Larkmoor Electrical</title>
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    @vite('resources/js/app.js')
</head>
<body><div id="app"></div><noscript>This app needs JavaScript.</noscript></body>
</html>
