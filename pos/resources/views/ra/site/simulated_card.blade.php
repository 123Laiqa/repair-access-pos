@extends('ra.site.layout')
@section('title','Test card')
@section('content')
<div class="form-card">
    @include('ra.site._progress', ['step' => 3])
    <span class="sample">Test only</span>
    <h1>Test card details</h1>
    <p class="small">This page stands in for the card provider on the test site. Only the test number 4242 4242 4242 4242 is accepted, and nothing is charged.</p>
    @include('ra.site._errors')
    <form method="POST" action="{{ route('ra.trial.simulated.submit', ['signup' => $signup->public_id]) }}" autocomplete="off">
        @csrf
        <input type="hidden" name="ref" value="{{ $ref }}">
        <div class="field"><label for="card">Card number</label><input id="card" name="card" inputmode="numeric" placeholder="4242 4242 4242 4242" required></div>
        <div class="row2">
            <div class="field"><label for="expiry">Expiry (MM/YY)</label><input id="expiry" name="expiry" placeholder="12/30" required></div>
            <div class="field"><label for="cvc">CVC</label><input id="cvc" name="cvc" inputmode="numeric" placeholder="123" required></div>
        </div>
        <button class="btn big" type="submit" style="width:100%">Save test card</button>
    </form>
    <p class="small" style="margin-top:14px"><a href="{{ route('ra.trial.payment', ['signup' => $signup->public_id]) }}">Back</a></p>
</div>
@endsection
