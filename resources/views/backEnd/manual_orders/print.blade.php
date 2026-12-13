<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Order Receipt</title>
    @include('backEnd.manual_orders.partials.receipt-styles')
</head>
<body class="mi-standalone mi-print-page">
    @include('backEnd.manual_orders.partials.receipt')
    <script>window.addEventListener('load', function () { window.print(); });</script>
</body>
</html>
