<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>This can't be done yet</title>
<style>body{margin:0;background:#f4f8fd;color:#213c59;font:15px/1.5 Inter,system-ui,-apple-system,Segoe UI,sans-serif}main{max-width:560px;margin:12vh auto;padding:32px;background:#fff;border:1px solid #dce8f4;border-radius:16px;box-shadow:0 8px 32px rgba(30,68,118,.055)}h1{margin:0 0 8px;font-size:22px;color:#122c49}a{color:#2583eb;font-weight:600}</style></head>
<body><main>
<h1>This can't be done yet</h1>
<p>{{ $exception->getMessage() ?: 'This record changed or is not ready for that step.' }}</p>
<p><a href="{{ url()->previous() }}">Go back</a></p>
</main></body>
</html>
