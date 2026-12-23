<?php

namespace App\Services;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Read-only register for issued sale documents and their existing allocations. */
final class RaRetailInvoiceLedger
{
    private const METHODS = ['cash', 'card_recorded', 'bank_transfer_recorded', 'gift_card', 'loyalty_points', 'store_credit'];
    private const LABELS = ['recorded_paid' => 'Recorded paid', 'refund_pending' => 'Refund pending',
        'partially_refunded' => 'Partially refunded', 'fully_refunded' => 'Fully refunded',
        'unpaid' => 'Balance due', 'partially_paid' => 'Partly paid — balance due',
        'refund_due' => 'Refund due', 'fully_credited' => 'Fully credited and settled',
        'partially_credited' => 'Partly credited and settled',
        'requires_review' => 'Review required'];

    private function scope(Request $request): array
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager', 'cashier'], true), 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status', 'approved')->exists(), 403);
        // Historical documents remain available for an assigned archived branch.
        $branches = DB::table('ra_branches')->where('ra_shop_id', $shop)
            ->when($user->ra_role !== 'owner', fn ($query) => $query->whereIn('id',
                DB::table('ra_branch_user')->where('ra_shop_id', $shop)->where('user_id', $user->id)->select('ra_branch_id')))
            ->orderBy('name')->get(['id', 'name']);
        return [$shop, $branches];
    }

    /** Status groups on the insight cards (switch invoice-tools). */
    public const SHOW = ['paid' => ['recorded_paid'], 'owed' => ['unpaid', 'partially_paid'],
        'refunded' => ['partially_refunded', 'fully_refunded', 'refund_pending', 'refund_due', 'fully_credited', 'partially_credited'], 'review' => ['requires_review']];

    /** Every sale the list would show, newest first, up to a limit. */
    public function rows(Request $request, int $limit): array
    {
        return $this->listing($request, $limit);
    }

    /** Counts and money for the cards. Without dates they cover the last 30 days. */
    public function insights(Request $request): array
    {
        $r = $request->duplicate(array_diff_key($request->query(), ['show' => 1, 'page' => 1]));
        $r->setUserResolver($request->getUserResolver());
        $month = !$r->filled('from') && !$r->filled('to') && !$r->filled('reference') && !$r->filled('q');
        if ($month) $r->query->set('from', now()->subDays(29)->toDateString());
        $all = $this->rows($r, 1000);
        $rows = $all['rows'];
        $in = fn (string $k) => $rows->whereIn('state', self::SHOW[$k]);
        return ['month' => $month, 'more' => $all['more'], 'count' => $rows->count(), 'gross' => (int) $rows->sum('gross_pence'), 'paid' => $in('paid')->count(), 'owed' => $in('owed')->count(),
            'owed_pence' => (int) $in('owed')->sum('balance_due_pence'), 'refunded' => $in('refunded')->count(), 'refunded_pence' => (int) $rows->sum('refunded_pence'), 'review' => $in('review')->count()];
    }

    public function listing(Request $request, ?int $all = null): array
    {
        [$shop, $branches] = $this->scope($request);
        $validated = $request->validate(['branch' => 'nullable|integer|min:1',
            'reference' => ['nullable', 'string', 'regex:/^(?:RA-)?[0-9]{1,18}$/i'],
            'mode' => 'nullable|string|in:all,accounts', 'show' => 'nullable|string|in:'.implode(',', array_keys(self::SHOW)),
            'q' => ['nullable', 'string', 'max:160', 'regex:/^[^\x00-\x1f\x7f]*$/u'],
            'page' => 'nullable|integer|min:1|max:1000000',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        // Only these normalized filters may continue into navigation links.
        // Customer lookup uses current directory data, never rewrites the invoice.
        $filters = ['mode' => $validated['mode'] ?? 'all'];
        foreach (['branch', 'from', 'to'] as $key) {
            if (isset($validated[$key]) && $validated[$key] !== '') $filters[$key] = $validated[$key];
        }
        $reference = trim((string) ($validated['reference'] ?? ''));
        $saleId = $reference !== '' ? (int) preg_replace('/^RA-/i', '', $reference) : null;
        if ($saleId !== null) $filters['reference'] = 'RA-'.str_pad((string) $saleId, 6, '0', STR_PAD_LEFT);
        $customerSearch = trim((string) ($validated['q'] ?? ''));
        if ($customerSearch !== '') $filters['q'] = $customerSearch;
        $currentPage = (int) ($validated['page'] ?? 1);
        $show = !empty($validated['show']) && \App\Services\Customers\RaPayMethods::enabled($shop) ? $validated['show'] : null;
        if ($show) $filters['show'] = $show;
        if (!empty($filters['from']) && !empty($filters['to']) && $filters['from'] > $filters['to']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }
        $ids = $branches->pluck('id')->map(fn ($id) => (int) $id)->all();
        $branch = isset($filters['branch']) ? (int) $filters['branch'] : null;
        abort_if($branch && !in_array($branch, $ids, true), 403, 'Branch access denied.');
        $accountFilter = static function ($query) use ($shop): void {
            $query->where(function ($account) use ($shop) {
                $account->where('ra_sales.payment_method', 'split_recorded')
                    ->orWhereExists(function ($marker) use ($shop) {
                        $marker->selectRaw('1')->from('ra_retail_payment_accounts as pa')
                            ->where('pa.ra_shop_id', $shop)->whereColumn('pa.ra_sale_id', 'ra_sales.id')
                            ->whereColumn('pa.ra_branch_id', 'ra_sales.ra_branch_id');
                    });
            });
        };
        $customerFilter = static function ($query) use ($shop, $customerSearch): void {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $customerSearch).'%';
            $query->whereExists(function ($customer) use ($shop, $pattern) {
                $customer->selectRaw('1')->from('ra_customers as c')->where('c.ra_shop_id', $shop)
                    ->whereColumn('c.id', 'ra_sales.ra_customer_id')
                    ->where(function ($text) use ($pattern) {
                        $text->whereRaw("c.name LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("c.phone LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("c.email LIKE ? ESCAPE '!'", [$pattern]);
                    });
            });
        };
        $result = DB::transaction(function () use ($all, $show,$shop, $ids, $branch, $filters,
            $saleId, $currentPage, $customerSearch, $accountFilter, $customerFilter) {
            $scoped = DB::table('ra_sales')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $ids);
            $query = (clone $scoped)->when($branch, fn ($query) => $query->where('ra_branch_id', $branch))
                ->when($saleId !== null, fn ($query) => $query->where('id', $saleId))
                ->when(!empty($filters['from']), fn ($query) => $query->where('created_at', '>=', $filters['from']))
                ->when(!empty($filters['to']), fn ($query) => $query->where('created_at', '<',
                    \Carbon\Carbon::parse($filters['to'])->addDay()->toDateString()));
            if ($filters['mode'] === 'accounts') $accountFilter($query);
            if ($customerSearch !== '') $customerFilter($query);
            if ($all !== null || $show) {
                // The status is worked out per sale, so choosing one reads the sales first (the newest 1,000).
                $limit = $all ?? 1000;
                $sales = $query->orderByDesc('id')->limit($limit + 1)->get();
                $more = $sales->count() > $limit;
                $rows = $sales->take($limit)->chunk(250)->flatMap(fn ($c) => $this->reconcile($c->values()))->values();
                if ($show) $rows = $rows->whereIn('state', self::SHOW[$show])->values();
                if ($all !== null) return ['rows' => $rows, 'more' => $more];
                $page = new \Illuminate\Pagination\LengthAwarePaginator($rows->forPage($currentPage, 25)->values(), $rows->count(), 25, $currentPage, ['path' => url()->current()]);
                return [$page->appends($filters), null];
            }
            // Select accounts, customer and dates before pagination. Settled and
            // damaged account records stay visible; reconcile alone classifies them.
            $page = $query->orderByDesc('id')->paginate(25, ['*'], 'page', $currentPage)->appends($filters);
            $page->setCollection($this->reconcile($page->getCollection()));
            // Explain only an accessible exact receipt hidden by actual filters.
            // An empty later page alone must never imply a conflicting filter.
            $hint = null;
            if ($page->isEmpty() && $saleId !== null
                && ($branch || !empty($filters['from']) || !empty($filters['to'])
                    || $customerSearch !== '' || $filters['mode'] === 'accounts')) {
                $candidateQuery = (clone $scoped)->where('id', $saleId);
                $candidate = $candidateQuery->first(['id', 'ra_branch_id', 'created_at']);
                if ($candidate) {
                    $candidateDate = $candidate->created_at
                        ? \Carbon\Carbon::parse($candidate->created_at)->toDateString() : null;
                    $hiddenByBranch = $branch && $branch !== (int) $candidate->ra_branch_id;
                    $hiddenByDate = (!empty($filters['from']) || !empty($filters['to']))
                        && ($candidateDate === null
                            || (!empty($filters['from']) && $candidateDate < $filters['from'])
                            || (!empty($filters['to']) && $candidateDate > $filters['to']));
                    $customerCandidate = clone $candidateQuery;
                    if ($customerSearch !== '') $customerFilter($customerCandidate);
                    $hiddenByCustomer = $customerSearch !== '' && !$customerCandidate->exists();
                    $accountCandidate = clone $candidateQuery;
                    if ($filters['mode'] === 'accounts') $accountFilter($accountCandidate);
                    $hiddenByMode = $filters['mode'] === 'accounts' && !$accountCandidate->exists();
                    if ($hiddenByBranch || $hiddenByDate || $hiddenByCustomer || $hiddenByMode) {
                        $hint = ['reference' => 'RA-'.str_pad((string) $candidate->id, 6, '0', STR_PAD_LEFT),
                            'issued_date' => $candidate->created_at
                                ? \Carbon\Carbon::parse($candidate->created_at)->format('j M Y') : null,
                            'branch_id' => (int) $candidate->ra_branch_id,
                            'different_branch' => (bool) $hiddenByBranch,
                            'outside_date_range' => (bool) $hiddenByDate,
                            'different_customer' => $hiddenByCustomer, 'outside_account_mode' => $hiddenByMode];
                    }
                }
            }
            return [$page, $hint];
        });
        if ($all !== null) return $result;
        [$invoices, $referenceHint] = $result;
        if ($referenceHint) $referenceHint['branch_name'] = $branches->firstWhere('id', $referenceHint['branch_id'])?->name;
        return compact('branches', 'filters', 'invoices', 'referenceHint');
    }

    public function detail(Request $request, int $id): array
    {
        [$shop, $branches] = $this->scope($request);
        return DB::transaction(function () use ($shop, $branches, $id) {
            $sale = DB::table('ra_sales')->where('ra_shop_id', $shop)->where('id', $id)->first();
            abort_unless($sale, 404);
            abort_unless($branches->contains(fn ($branch) => (int) $branch->id === (int) $sale->ra_branch_id), 403);
            $invoice = $this->reconcile(collect([$sale]))->first();
            // Validate only links shown on this detail page, using the same
            // read-only reader that the destination uses. Listing stays batched.
            foreach ($invoice['credits'] as &$credit) {
                if (!($credit['historical_copy_available'] ?? false)) continue;
                try {
                    $copy = app(RaRetailDocuments::class)->creditForDisplay($shop, $credit['id']);
                    $available = ($copy['source'] ?? null) === 'legacy_current_records';
                } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
                    if ($error->getStatusCode() !== 409) throw $error;
                    $available = false;
                }
                if (!$available) {
                    $credit['historical_copy_available'] = false;
                    $credit['title'] = 'Document needs review';
                    $invoice['issues'][] = 'The historical refund copy '.$credit['number'].' needs an integrity review of its available records.';
                }
            }
            unset($credit);
            $invoice['exchanges'] = DB::table('ra_retail_exchanges')->where('ra_shop_id', $shop)
                ->where('ra_branch_id', $sale->ra_branch_id)
                ->where(fn ($query) => $query->where('original_sale_id', $id)->orWhere('replacement_sale_id', $id))
                ->orderBy('id')->get(['id', 'ra_sale_return_id', 'original_sale_id', 'replacement_sale_id']);
            return $invoice;
        });
    }

    private function encode(array $data): string
    {
        $canonical = function (array $value) use (&$canonical): array {
            if (!array_is_list($value)) ksort($value);
            foreach ($value as $key => $child) if (is_array($child)) $value[$key] = $canonical($child);
            return $value;
        };
        return json_encode($canonical($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function snapshot(?object $row, object $sale, string $kind): ?array
    {
        if (!$row || (int) $row->ra_shop_id !== (int) $sale->ra_shop_id
            || (int) $row->ra_branch_id !== (int) $sale->ra_branch_id || (int) $row->ra_sale_id !== (int) $sale->id) return null;
        try {
            $data = json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data) || ($data['version'] ?? null) !== 1 || ($data['kind'] ?? null) !== $kind
                || ($data['source'] ?? null) !== 'issued_snapshot' || ($data['shop_id'] ?? null) !== (int) $sale->ra_shop_id
                || ($data['branch_id'] ?? null) !== (int) $sale->ra_branch_id || ($data['sale_id'] ?? null) !== (int) $sale->id
                || ($data['issued_at'] ?? null) !== $row->issued_at
                || !hash_equals($row->snapshot_sha256, hash('sha256', $this->encode($data)))
                || !is_array($data['totals'] ?? null) || !is_int($data['totals']['gross_pence'] ?? null)
                || !is_int($data['totals']['recorded_vat_pence'] ?? null)) return null;
            return $data;
        } catch (\JsonException $error) {
            return null;
        }
    }

    /** Batch-load only the current page's source records; never fill gaps by writing on GET. */
    private function reconcile(Collection $sales): Collection
    {
        if ($sales->isEmpty()) return collect();
        $ids = $sales->pluck('id');
        $documents = DB::table('ra_retail_sale_documents')->whereIn('ra_sale_id', $ids)->get()->keyBy('ra_sale_id');
        $saleLines = DB::table('ra_sale_lines')->whereIn('ra_sale_id', $ids)->orderBy('id')->get()->groupBy('ra_sale_id');
        $payments = DB::table('ra_payments')->whereIn('ra_sale_id', $ids)->orderBy('id')->get()->groupBy('ra_sale_id');
        $stripeAttempts = DB::table('ra_stripe_payment_attempts')->whereIn('ra_sale_id', $ids)->get()->groupBy('ra_sale_id');
        $accounts = DB::table('ra_retail_payment_accounts')->whereIn('ra_sale_id', $ids)->get()->groupBy('ra_sale_id');
        $refunds = DB::table('ra_sale_refunds')->whereIn('ra_sale_id', $ids)->orderBy('id')->get()->groupBy('ra_sale_id');
        $credits = DB::table('ra_credit_notes')->whereIn('ra_sale_id', $ids)->orderBy('id')->get();
        $creditDocuments = DB::table('ra_retail_credit_documents')->whereIn('ra_credit_note_id', $credits->pluck('id'))->get()->keyBy('ra_credit_note_id');
        $credits = $credits->groupBy('ra_sale_id');
        $returns = DB::table('ra_sale_returns')->whereIn('ra_sale_id', $ids)->get();
        $returnLines = DB::table('ra_sale_return_lines')->whereIn('ra_sale_return_id', $returns->pluck('id'))->get()->groupBy('ra_sale_return_id');
        $returns = $returns->keyBy('id');
        $voids = DB::table('ra_sale_voids')->whereIn('ra_sale_id', $ids)->whereNotIn('status', ['cancelled', 'rejected'])->get()->groupBy('ra_sale_id');
        return $sales->map(function ($sale) use ($documents, $saleLines, $payments, $stripeAttempts, $accounts, $refunds, $credits, $creditDocuments, $returns, $returnLines, $voids) {
            $issues = []; $documentIssues = []; $documentReview = [];
            $reference = 'RA-'.str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT);
            $documentRow = $documents->get($sale->id);
            $document = $this->snapshot($documentRow, $sale, 'sale');
            $source = $documentRow ? 'invalid_snapshot' : 'legacy_no_snapshot';
            if (!$documentRow) {
                $documentIssues[] = 'Historical sale: no original identity snapshot was saved. Number and amounts are transaction references; invoice completeness needs review.';
            } elseif (!$document) {
                $documentIssues[] = 'The saved sale document failed its identity or integrity check. Do not use it as a verified invoice.';
            } else {
                $source = 'issued_snapshot';
                if (($document['document_number'] ?? null) !== $reference || !is_array($document['seller'] ?? null)
                    || !is_array($document['buyer'] ?? null) || !is_array($document['lines'] ?? null)
                    || !is_array($document['payment'] ?? null) || !is_bool($document['has_margin'] ?? null)
                    || !is_string($document['seller']['name'] ?? null)
                    || !is_string($document['seller']['branch_name'] ?? null)
                    || !is_string($document['seller']['address'] ?? null)
                    || !array_key_exists('name', $document['buyer']) || !array_key_exists('address', $document['buyer'])
                    || !(is_string($document['buyer']['name']) || $document['buyer']['name'] === null)
                    || !(is_string($document['buyer']['address']) || $document['buyer']['address'] === null)) {
                    $documentIssues[] = 'The saved sale document is incomplete or has a different number.';
                    $source = 'invalid_snapshot'; $document = null;
                }
            }
            $gross = $document['totals']['gross_pence'] ?? (int) $sale->total_pence;
            $vat = $document['totals']['recorded_vat_pence'] ?? (int) $sale->vat_pence;
            $isAccount = $accounts->has($sale->id) || $sale->payment_method === 'split_recorded'
                || array_key_exists('version', $document['payment'] ?? []);
            if ($sale->status !== 'completed' || $gross <= 0 || $vat < 0 || $vat > $gross
                || (int) $sale->total_pence !== $gross || (int) $sale->vat_pence !== $vat
                || (int) $sale->subtotal_pence !== $gross - $vat
                || (!$isAccount && ((int) $sale->paid_pence !== $gross
                    || !in_array($sale->payment_method, [...self::METHODS, 'stripe'], true)))) {
                $issues[] = $isAccount ? 'The sale totals or status differ from the issued invoice.'
                    : 'The sale totals, paid amount or status do not match the supported fully paid retail transaction.';
            }
            if ($document && (($document['payment']['paid_pence'] ?? null) !== (int) $sale->paid_pence
                || ($document['payment']['method'] ?? null) !== $sale->payment_method
                || ($document['payment']['tendered_pence'] ?? null) !== (int) $sale->tendered_pence
                || ($document['payment']['change_pence'] ?? null) !== (int) $sale->change_pence)) {
                $issues[] = 'The sale payment summary differs from the issued document.';
            }
            $lines = $saleLines->get($sale->id, collect())->keyBy('id');
            if ($lines->isEmpty() || (int) $lines->sum('line_pence') !== $gross || (int) $lines->sum('vat_pence') !== $vat) {
                $issues[] = 'The recorded sale lines do not reconcile to the original document totals.';
            }
            if ($document) {
                if (count($document['lines']) !== $lines->count()) $issues[] = 'The saved document and sale have different item counts.';
                $seen = [];
                foreach ($document['lines'] as $item) {
                    $lineId = is_array($item) && is_int($item['sale_line_id'] ?? null) ? $item['sale_line_id'] : null;
                    if ($lineId === null || isset($seen[$lineId])) {
                        $issues[] = 'The saved document has invalid or repeated original item references.';
                        $document = null; $source = 'invalid_snapshot';
                        break;
                    }
                    $seen[$lineId] = true;
                    $line = $lines->get($lineId);
                    if (!$line || ($item['product_id'] ?? null) !== (int) $line->ra_product_id
                        || ($item['quantity'] ?? null) !== (int) $line->quantity
                        || ($item['unit_pence'] ?? null) !== (int) $line->unit_pence
                        || ($item['gross_pence'] ?? null) !== (int) $line->line_pence
                        || ($item['recorded_vat_pence'] ?? null) !== (int) $line->vat_pence) {
                        $issues[] = 'An original sale line differs from its frozen price, quantity or tax snapshot.';
                        break;
                    }
                }
            }
            if ($isAccount) {
                return $this->accountInvoice($sale, $document, $source, $gross, $vat, array_merge($documentIssues, $issues),
                    $voids->get($sale->id, collect())->isNotEmpty());
            }
            $allocatedPayments = $payments->get($sale->id, collect());
            if ($sale->payment_method === 'stripe'
                && !$this->verifiedStripeAllocation($sale, $stripeAttempts->get($sale->id, collect()), $lines, $allocatedPayments)) {
                $issues[] = 'The Stripe payment is missing its verified matching provider attempt or needs reconciliation. Do not take another payment without reviewing it.';
            }
            $paid = (int) $allocatedPayments->sum('amount_pence');
            if ($allocatedPayments->isEmpty() || $paid !== $gross || $allocatedPayments->contains(fn ($payment) =>
                (int) $payment->amount_pence <= 0 || $payment->method !== $sale->payment_method)) {
                $issues[] = 'The payment entries allocated to this sale do not match its full recorded payment.';
            }
            if ($voids->get($sale->id, collect())->isNotEmpty()) $issues[] = 'An active void request needs owner review. It has not reversed this invoice.';
            $sameScope = fn ($row) => (int) $row->ra_shop_id === (int) $sale->ra_shop_id
                && (int) $row->ra_branch_id === (int) $sale->ra_branch_id;
            $allRefunds = $refunds->get($sale->id, collect());
            $allCredits = $credits->get($sale->id, collect());
            if ($allRefunds->contains(fn ($row) => !$sameScope($row)) || $allCredits->contains(fn ($row) => !$sameScope($row))) {
                $issues[] = 'Refund or credit records have inconsistent shop or branch scope.';
            }
            // Never expose details from a mismatched tenant/branch row even in a diagnostic.
            $saleRefunds = $allRefunds->filter($sameScope);
            $saleCredits = $allCredits->filter($sameScope);
            $completed = 0; $pending = 0; $creditTotal = 0; $creditVat = 0;
            $refundRows = []; $creditRows = []; $perReturn = [];
            foreach ($saleRefunds as $refund) {
                $amount = (int) $refund->amount_pence;
                $return = $returns->get($refund->ra_sale_return_id);
                $matching = $saleCredits->where('ra_sale_refund_id', $refund->id);
                if ($amount <= 0 || !in_array($refund->method, self::METHODS, true)
                    || !in_array($refund->status, ['pending', 'completed', 'cancelled'], true)
                    || !$return || !$sameScope($return) || (int) $return->ra_sale_id !== (int) $sale->id) {
                    $issues[] = 'A refund has an invalid amount, method, state or original return link.';
                }
                if (in_array($refund->status, ['pending', 'completed'], true)) {
                    if (!$return || !in_array($return->status, ['approved', 'completed'], true)) $issues[] = 'An active refund lacks an approved original return.';
                    $perReturn[$refund->ra_sale_return_id] = ($perReturn[$refund->ra_sale_return_id] ?? 0) + $amount;
                }
                if ($refund->status === 'completed') {
                    $completed += $amount;
                    $note = $matching->first();
                    if (!$refund->completed_at || $matching->count() !== 1 || !$note
                        || (int) $note->ra_sale_return_id !== (int) $refund->ra_sale_return_id
                        || (int) $note->total_pence !== $amount) $issues[] = 'A completed refund lacks its single matching credit note.';
                } elseif ($refund->status === 'pending') {
                    $pending += $amount;
                    if ($matching->isNotEmpty()) $issues[] = 'A pending refund already has a credit note.';
                } elseif ($matching->isNotEmpty()) $issues[] = 'A cancelled refund has a credit note.';
                $refundRows[] = ['id' => (int) $refund->id, 'return_id' => (int) $refund->ra_sale_return_id,
                    'amount_pence' => $amount, 'method' => $refund->method, 'status' => $refund->status,
                    'completed_at' => $refund->completed_at, 'reference' => $refund->settlement_reference];
            }
            foreach ($perReturn as $returnId => $activeAmount) {
                $items = $returnLines->get($returnId, collect());
                if ($items->isEmpty() || $activeAmount > (int) $items->sum('amount_pence')) $issues[] = 'Refunds reserved or completed exceed their recorded return amount.';
                $returnGross = (int) $items->sum('amount_pence');
                $returnVat = (int) $items->sum('vat_pence');
                $returnCompleted = (int) $saleRefunds->where('ra_sale_return_id', $returnId)->where('status', 'completed')->sum('amount_pence');
                $returnCreditedVat = (int) $saleCredits->where('ra_sale_return_id', $returnId)->sum('vat_pence');
                if ($returnCreditedVat > $returnVat || ($returnGross > 0 && $returnCompleted === $returnGross && $returnCreditedVat !== $returnVat)) {
                    $issues[] = 'The credited VAT does not reconcile with the recorded return.';
                }
                foreach ($items as $item) {
                    $original = $lines->get($item->ra_sale_line_id);
                    if (!$original || (int) $item->quantity <= 0 || (int) $item->quantity > (int) $original->quantity
                        || (int) $item->amount_pence < 0 || (int) $item->amount_pence > (int) $original->line_pence
                        || (int) $item->vat_pence < 0 || (int) $item->vat_pence > (int) $original->vat_pence) {
                        $issues[] = 'Returned items do not reconcile with this invoice.';
                    }
                }
            }
            foreach ($saleCredits as $note) {
                $refund = $saleRefunds->firstWhere('id', $note->ra_sale_refund_id);
                $creditTotal += (int) $note->total_pence; $creditVat += (int) $note->vat_pence;
                if (!$refund || $refund->status !== 'completed' || (int) $refund->amount_pence !== (int) $note->total_pence
                    || (int) $refund->ra_sale_return_id !== (int) $note->ra_sale_return_id
                    || (int) $note->total_pence <= 0 || (int) $note->vat_pence < 0 || (int) $note->net_pence < 0
                    || (int) $note->net_pence + (int) $note->vat_pence !== (int) $note->total_pence) {
                    $issues[] = 'A credit note has no matching completed refund or its amounts do not reconcile.';
                }
                $row = $creditDocuments->get($note->id);
                $creditDocument = $this->snapshot($row, $sale, 'credit');
                $number = 'CN-'.str_pad((string) $note->id, 6, '0', STR_PAD_LEFT);
                $historicalCopyAvailable = false;
                if (!$row) {
                    // Absence is different from a damaged saved document. This
                    // link opens the existing read-only copy; it never issues or
                    // restores a snapshot, and reconciliation remains withheld.
                    $sourceReturn = $returns->get($note->ra_sale_return_id);
                    $sourceItems = $returnLines->get($note->ra_sale_return_id, collect());
                    $historicalCopyAvailable = $source !== 'invalid_snapshot' && $sale->status === 'completed'
                        && $refund && $sameScope($refund) && $refund->status === 'completed' && $refund->completed_at
                        && in_array($refund->method, self::METHODS, true)
                        && (int) $refund->ra_sale_id === (int) $sale->id
                        && (int) $refund->ra_sale_return_id === (int) $note->ra_sale_return_id
                        && (int) $refund->amount_pence === (int) $note->total_pence
                        && $sourceReturn && $sameScope($sourceReturn)
                        && (int) $sourceReturn->ra_sale_id === (int) $sale->id
                        && in_array($sourceReturn->status, ['approved', 'completed'], true)
                        && (int) $note->total_pence > 0 && (int) $note->net_pence >= 0 && (int) $note->vat_pence >= 0
                        && (int) $note->net_pence + (int) $note->vat_pence === (int) $note->total_pence
                        && $sourceItems->isNotEmpty()
                        && (int) $note->total_pence <= (int) $sourceItems->sum('amount_pence')
                        && (int) $note->vat_pence <= (int) $sourceItems->sum('vat_pence')
                        && $sourceItems->every(function ($item) use ($lines) {
                            $original = $lines->get($item->ra_sale_line_id);
                            return $original && (int) $item->quantity > 0 && (int) $item->quantity <= (int) $original->quantity
                                && (int) $item->amount_pence >= 0 && (int) $item->amount_pence <= (int) $original->line_pence
                                && (int) $item->vat_pence >= 0
                                && (int) $item->vat_pence <= min((int) $item->amount_pence, (int) $original->vat_pence);
                        });
                    $documentIssues[] = 'Historical credit '.$number.': no original credit document snapshot was saved. Its issued document details remain unverified.';
                } elseif (!$creditDocument || ($creditDocument['credit_id'] ?? null) !== (int) $note->id
                    || !is_string($creditDocument['title'] ?? null)
                    || ($creditDocument['document_number'] ?? null) !== $number
                    || ($creditDocument['refund_id'] ?? null) !== (int) $note->ra_sale_refund_id
                    || ($creditDocument['return_id'] ?? null) !== (int) $note->ra_sale_return_id
                    || ($creditDocument['method'] ?? null) !== $refund?->method
                    || ($creditDocument['original_sale_number'] ?? null) !== $reference
                    || ($creditDocument['totals']['gross_pence'] ?? null) !== (int) $note->total_pence
                    || ($creditDocument['totals']['recorded_vat_pence'] ?? null) !== (int) $note->vat_pence
                    || ($creditDocument['issued_at'] ?? null) !== $note->issued_at
                    || ($creditDocument['status'] ?? null) !== $row?->status) {
                    $documentIssues[] = 'The saved credit document '.$number.' failed its identity, integrity or transaction-link checks. It cannot be replaced by a historical copy.';
                    $creditDocument = null;
                } elseif ($creditDocument['status'] !== 'ready') {
                    $documentReview[] = 'Credit '.$number.' has incomplete invoice or item/VAT allocation details. Its recorded refund amount is retained.';
                }
                $creditRows[] = ['id' => (int) $note->id, 'number' => $number,
                    'refund_id' => (int) $note->ra_sale_refund_id, 'return_id' => (int) $note->ra_sale_return_id,
                    'amount_pence' => (int) $note->total_pence, 'issued_at' => $note->issued_at,
                    'document_status' => $creditDocument['status'] ?? 'unverified',
                    'historical_copy_available' => (bool) $historicalCopyAvailable,
                    'title' => $creditDocument ? ($creditDocument['title'] ?? 'Refund document')
                        : ($historicalCopyAvailable ? 'Historical refund copy — original snapshot unavailable' : 'Document needs review')];
            }
            if ($completed + $pending > $paid || $creditTotal !== $completed || $creditTotal > $gross || $creditVat > $vat) {
                $issues[] = 'Refund, credit and original payment totals do not reconcile. Credits and refunds must describe the same event once.';
            }
            // Missing document evidence may allow an honestly labelled copy,
            // but a broken financial chain must never advertise one. Preserve
            // every existing check and merge all warnings back into the result.
            if ($issues) {
                foreach ($creditRows as &$creditRow) {
                    if ($creditRow['historical_copy_available']) {
                        $creditRow['historical_copy_available'] = false;
                        $creditRow['title'] = 'Document needs review';
                    }
                }
                unset($creditRow);
            }
            $issues = array_values(array_unique(array_merge($documentIssues, $issues)));
            $recordedState = $issues ? null : ($pending > 0 ? 'refund_pending'
                : ($completed === $gross ? 'fully_refunded' : ($completed > 0 ? 'partially_refunded' : 'recorded_paid')));
            $state = $issues || $documentReview ? 'requires_review' : $recordedState;
            return ['sale_id' => (int) $sale->id, 'branch_id' => (int) $sale->ra_branch_id, 'is_account' => false,
                'reference' => $reference, 'issued_at' => $document['issued_at'] ?? $sale->created_at,
                'document_type' => $document && $document['has_margin'] ? 'Margin scheme sales invoice' : 'Sale receipt',
                'document_source' => $source, 'document' => $document,
                'customer' => $document ? ($document['buyer']['name'] ?: 'Walk-in') : 'Original identity unavailable',
                'branch' => $document['seller']['branch_name'] ?? ('Branch #'.$sale->ra_branch_id),
                'state' => $state, 'state_label' => self::LABELS[$state],
                'recorded_state' => $recordedState, 'recorded_state_label' => $recordedState ? self::LABELS[$recordedState] : null,
                'issues' => $issues, 'document_review' => $documentReview, 'can_reconcile' => !$issues,
                'gross_pence' => $gross, 'payments_pence' => $paid, 'refunded_pence' => $completed,
                'credited_pence' => $creditTotal, 'pending_refund_pence' => $pending,
                'net_document_pence' => !$issues ? $gross - $creditTotal : null,
                'retained_payment_pence' => !$issues ? $paid - $completed : null,
                'unmatched_pence' => !$issues ? ($gross - $creditTotal) - ($paid - $completed) : null,
                'payments' => $allocatedPayments, 'refunds' => $refundRows, 'credits' => $creditRows];
        });
    }

    /** A tagged sale keeps its issued payment summary; later receipts and goods credits are appended. */
    private function accountInvoice(object $sale, ?array $document, string $source, int $gross, int $vat,
        array $issues, bool $activeVoid): array
    {
        $reference = 'RA-'.str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT);
        $summary = null; $documentReview = []; $creditRows = []; $refundRows = []; $checkingDocument = false;
        try {
            if ($document && $source === 'issued_snapshot') {
                // Use the document reader's versioned display checks as well as
                // the ledger's frozen line/header checks above.
                $checkingDocument = true;
                $checked = app(RaRetailDocuments::class)->saleForDisplay((int) $sale->ra_shop_id, (int) $sale->id);
                abort_unless($this->encode($checked) === $this->encode($document), 409);
                $checkingDocument = false;
            }
            $service = app(RaRetailTenderService::class);
            $summary = $service->current((int) $sale->ra_shop_id, (int) $sale->id);
            abort_unless($summary, 409, 'The payment account is missing.');
            if (!$document || $source !== 'issued_snapshot') {
                $issues[] = 'The payment account has no verified original invoice snapshot.';
            } else {
                $initial = $summary['initial_payment'];
                if (!$initial || $this->encode($document['payment']) !== $this->encode($initial)
                    || $summary['gross_pence'] !== $gross
                    || (int) $summary['account']->original_vat_pence !== $vat
                    || ($document['buyer']['customer_id'] ?? null) !== ($sale->ra_customer_id ? (int) $sale->ra_customer_id : null)
                    || ($initial['balance_due_pence'] > 0 && trim((string) $document['buyer']['name']) === '')) {
                    $issues[] = 'The issued customer, initial payments or invoice totals differ from the payment account.';
                }
            }
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            if ($error->getStatusCode() !== 409) throw $error;
            $summary = null;
            if ($checkingDocument) { $document = null; $source = 'invalid_snapshot'; }
            $issues[] = 'The payment account or its immutable documents failed an integrity check. Review the records before taking or returning money.';
        }
        if ($activeVoid) $issues[] = 'An active void request needs owner review. It has not reversed this invoice.';
        if ($summary) {
            foreach ($summary['credits'] as $credit) {
                $copy = $credit->document;
                $matched = $document && $this->encode($copy['seller']) === $this->encode($document['seller'])
                    && $this->encode($copy['buyer']) === $this->encode($document['buyer'])
                    && $copy['original_sale_number'] === $reference
                    && $copy['original_sale_date'] === $document['issued_at']
                    && $copy['original_sale_source'] === 'issued_snapshot';
                if ($matched) {
                    $originalItems = collect($document['lines'])->keyBy('sale_line_id');
                    foreach ($copy['returned_items'] as $item) {
                        $original = $originalItems->get($item['sale_line_id']);
                        if (!$original || $this->encode(array_intersect_key($item, $original)) !== $this->encode($original)) {
                            $matched = false;
                            break;
                        }
                    }
                }
                if (!$matched) $issues[] = 'An account credit differs from the original frozen supplier, customer or sale items.';
                $status = $matched ? ($copy['document_status'] ?? 'requires_review') : 'unverified';
                if ($matched && $status !== 'ready') {
                    $documentReview[] = $copy['document_number'].' preserves the goods credit, but its original invoice evidence needs review.';
                }
                $creditRows[] = ['id' => (int) $credit->id, 'number' => $copy['document_number'],
                    'refund_id' => null, 'return_id' => (int) $credit->ra_sale_return_id,
                    'amount_pence' => (int) $credit->total_pence, 'issued_at' => $credit->issued_at,
                    'document_status' => $status, 'title' => $matched ? $copy['title'] : 'Document needs review',
                    'route' => 'ra.account-credits.show'];
            }
            foreach ($summary['refunds'] as $refund) {
                $refundRows[] = ['id' => (int) $refund->id, 'return_id' => (int) $refund->ra_sale_return_id,
                    'amount_pence' => (int) $refund->amount_pence, 'method' => $refund->method,
                    'status' => $refund->status, 'completed_at' => $refund->completed_at,
                    'reference' => $refund->settlement_reference];
            }
        }
        $issues = array_values(array_unique($issues));
        $recordedState = null;
        if (!$issues && $summary) {
            $recordedState = $summary['pending_refund_pence'] > 0 ? 'refund_pending'
                : ($summary['refund_due_pence'] > 0 ? 'refund_due'
                : ($summary['balance_due_pence'] > 0
                    ? ($summary['paid_pence'] > $summary['refunded_pence'] ? 'partially_paid' : 'unpaid')
                : ($summary['credited_pence'] === $gross ? 'fully_credited'
                : ($summary['credited_pence'] > 0 ? 'partially_credited' : 'recorded_paid'))));
        }
        $state = $issues || $documentReview ? 'requires_review' : $recordedState;
        return ['sale_id' => (int) $sale->id, 'branch_id' => (int) $sale->ra_branch_id, 'is_account' => true,
            'reference' => $reference, 'issued_at' => $document['issued_at'] ?? $sale->created_at,
            'document_type' => $document && $document['has_margin'] ? 'Margin scheme sales invoice' : 'Sale receipt',
            'document_source' => $source, 'document' => $document,
            'customer' => $document ? ($document['buyer']['name'] ?: 'Walk-in') : 'Original identity unavailable',
            'branch' => $document['seller']['branch_name'] ?? ('Branch #'.$sale->ra_branch_id),
            'state' => $state, 'state_label' => self::LABELS[$state],
            'recorded_state' => $recordedState, 'recorded_state_label' => $recordedState ? self::LABELS[$recordedState] : null,
            'issues' => $issues, 'document_review' => $documentReview, 'can_reconcile' => !$issues,
            'gross_pence' => $gross, 'payments_pence' => $summary['paid_pence'] ?? null,
            'refunded_pence' => $summary['refunded_pence'] ?? null, 'credited_pence' => $summary['credited_pence'] ?? null,
            'pending_refund_pence' => $summary['pending_refund_pence'] ?? null,
            'net_document_pence' => !$issues ? $gross - $summary['credited_pence'] : null,
            'retained_payment_pence' => !$issues ? $summary['paid_pence'] - $summary['refunded_pence'] : null,
            'unmatched_pence' => !$issues ? $summary['balance_pence'] : null,
            'balance_due_pence' => !$issues ? $summary['balance_due_pence'] : null,
            'refund_due_pence' => !$issues ? $summary['refund_due_pence'] : null,
            'payments' => $summary['payments'] ?? collect(), 'refunds' => $refundRows, 'credits' => $creditRows];
    }

    private function verifiedStripeAllocation(object $sale, Collection $attempts, Collection $lines, Collection $payments): bool
    {
        $attempt = $attempts->first();
        if ($attempts->count() !== 1 || !$attempt || $payments->count() !== 1
            || (int) $attempt->ra_shop_id !== (int) $sale->ra_shop_id
            || (int) $attempt->ra_branch_id !== (int) $sale->ra_branch_id
            || $attempt->status !== 'completed' || !$attempt->verified_at || !$attempt->paid_at
            || !in_array($attempt->mode, ['test', 'live'], true) || $attempt->currency !== 'gbp'
            || (int) $attempt->amount_pence !== (int) $sale->total_pence
            || !preg_match('/^cs_'.preg_quote($attempt->mode, '/').'_[A-Za-z0-9]+$/D', (string) $attempt->stripe_checkout_session_id)
            || !preg_match('/^pi_[A-Za-z0-9]+$/D', (string) $attempt->stripe_payment_intent_id)) return false;
        try { $quote = app(RaStripeCartSnapshot::class)->read($attempt); }
        catch (\Illuminate\Validation\ValidationException $e) { return false; }
        if ($quote['vat_pence'] !== (int) $sale->vat_pence || count($quote['lines']) !== $lines->count()
            || $quote['customer_id'] !== ($sale->ra_customer_id ? (int) $sale->ra_customer_id : null)) return false;
        $byProduct = $lines->keyBy('ra_product_id');
        foreach ($quote['lines'] as $item) {
            $line = $byProduct->get($item['product_id']);
            if (!$line || $item['name'] !== $line->product_name || $item['sku'] !== $line->sku
                || $item['quantity'] !== (int) $line->quantity || $item['unit_pence'] !== (int) $line->unit_pence
                || $item['gross_pence'] !== (int) $line->line_pence || $item['vat_bps'] !== (int) $line->vat_bps
                || $item['vat_pence'] !== (int) $line->vat_pence) return false;
        }
        return true;
    }
}
