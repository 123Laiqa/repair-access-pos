<span class="pill {{ ['waiting' => 'pending', 'received' => 'approved', 'not_received' => 'rejected', 'cancelled' => 'archived'][$status] ?? '' }}">{{ $words[$status] ?? $status }}</span>
