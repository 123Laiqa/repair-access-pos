@extends('ra.layout')
@section('title','Print agent key')
@section('topbar','Print agent')
@section('content')
<style>.ra-secret{display:block;overflow-wrap:anywhere;white-space:pre-wrap;padding:14px;background:#eef3f8;border-radius:9px;font-family:monospace}</style>
<h1>Save this key now</h1>
<p><strong>It is shown only once.</strong> Anyone with this key can collect your shop's print jobs, so keep it on the shop computer only. Don't send it by chat, email or screenshot.</p>
<section class="card"><strong>Print agent key</strong><code class="ra-secret">{{ $token }}</code></section>
<section class="card"><h2>Start the agent</h2>
<p>Save the key in a file called <code>print-agent-key.txt</code> next to the agent, then run one of these on the shop computer:</p>
<p class="muted">Network receipt printer (most Epson, Star and similar printers, port 9100):</p>
<code class="ra-secret">python3 ra_print_agent.py --server {{ $server }} --key-file print-agent-key.txt --printer tcp://192.168.1.50:9100</code>
<p class="muted">Printer installed on a Mac or Linux computer:</p>
<code class="ra-secret">python3 ra_print_agent.py --server {{ $server }} --key-file print-agent-key.txt --printer lp:PRINTER_NAME</code>
<p class="muted">Not sure yet? Save each job as a file to check what would print:</p>
<code class="ra-secret">python3 ra_print_agent.py --server {{ $server }} --key-file print-agent-key.txt --printer folder:./printed</code>
<p>Replace the printer address with your own. Then use Print a test page.</p></section>
<p><a href="{{ route('ra.print-agent') }}">Back to Print agent</a></p>
@endsection
