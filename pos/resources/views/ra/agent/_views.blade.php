{{-- AI view or Classic view, in the header of every page. --}}
@unless(\App\Services\RaAppWeb::inside()){{-- the phone app has its own switch --}}
<form class="ra-views" method="POST" action="{{ route('ra.agent.view') }}" role="group" aria-label="Choose your view">@csrf
<button name="view" value="ai" type="submit" aria-pressed="{{ $ai ? 'true' : 'false' }}">AI <span class="w">view</span></button><button name="view" value="classic" type="submit" aria-pressed="{{ $ai ? 'false' : 'true' }}">Classic <span class="w">view</span></button></form>
@endunless
