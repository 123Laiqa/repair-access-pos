<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Open Super Admin from CRM</title></head>
<body>
<main>
    <h1>Open Super Admin from CRM</h1>
    <p>You are signed in to Super Admin. Paste the one-time code from your owner-only CRM menu to open the selected page.</p>
    <form method="post" action="{{ route('ra.crm-super-admin.consume', [], false) }}">
        @csrf
        <label for="code">One-time code</label>
        <input type="password" id="code" name="code" required maxlength="64" minlength="64" autocomplete="off" spellcheck="false">
        <button type="submit">Open selected page</button>
    </form>
</main>
</body>
</html>
