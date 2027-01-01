<?php

use Illuminate\Support\Facades\Route;

// Pages added so a phone trader's screens match its old POS (1 Jan 2027). Every one answers 404 unless the shop has the phone trader
// screens and is matched to its old POS (RA_PHONE_MATCH_SHOPS): the controller checks \App\Services\Phones\OldWords::for($user).
