<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RaGiftCards;
use App\Services\Reports\RaExpenses;
use App\Services\Reports\RaShopReports as R;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** All reports: a starred list, one page per report, print view and spreadsheet downloads. */
class RaShopReportsController extends Controller
{
    public function __construct(private R $reports, private RaGiftCards $access) {}

    /** @return array{int, array<int, string>} shop and the branches this person may see */
    private function actor(Request $r): array
    {
        [$shop, $ids] = $this->access->actor($r->user(), ['owner', 'manager']);
        abort_unless(R::enabled($shop), 403, 'Detailed reports are switched off for this shop.');
        return [$shop, DB::table('ra_branches')->whereIn('id', $ids)->orderBy('name')->pluck('name', 'id')->all()];
    }

    private function allowed(User $u, int $shop, string $key): array
    {
        abort_unless(isset(R::LIST[$key]), 404);
        abort_if(R::LIST[$key][3] && $u->ra_role !== 'owner', 403);
        abort_if($key === 'expenses' && !RaExpenses::enabled($shop), 404);
        return R::LIST[$key];
    }

    public function index(Request $r)
    {
        [$shop] = $this->actor($r);
        $list = array_filter(R::LIST, fn ($d, $k) => (!$d[3] || $r->user()->ra_role === 'owner') && ($k !== 'expenses' || RaExpenses::enabled($shop)), ARRAY_FILTER_USE_BOTH);
        return view('ra.reports.index', ['list' => $list, 'stars' => DB::table('ra_report_favourites')->where('user_id', $r->user()->id)->pluck('report')->all()]);
    }

    public function show(Request $r, string $report)
    {
        [$shop, $branches] = $this->actor($r);
        [$name, , $about, , $dated] = $this->allowed($r->user(), $shop, $report);
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'branch' => 'nullable|integer', 'format' => 'nullable|in:csv,xlsx']);
        $chips = R::chips();
        [$from, $to] = [$d['from'] ?? $chips['This month'][0], $d['to'] ?? $chips['This month'][1]];
        if ($from > $to) $to = $from;
        if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > 370) throw ValidationException::withMessages(['from' => 'Choose a period of up to a year.']);
        $branch = (int) ($d['branch'] ?? 0) ?: null;
        abort_if($branch && !isset($branches[$branch]), 403);
        $data = $this->reports->build($report, $shop, $from, $to, $branch ? [$branch] : ($r->user()->ra_role === 'owner' ? null : array_keys($branches)));
        if ($format = $d['format'] ?? null) return $this->download($format, 'report-'.$report.($dated ? '-'.$from.'-to-'.$to : '-'.now()->format('Y-m-d')), $name, $data);
        return view('ra.reports.show', compact('report', 'name', 'about', 'dated', 'from', 'to', 'branch', 'branches', 'chips', 'data') + [
            'starred' => DB::table('ra_report_favourites')->where('user_id', $r->user()->id)->where('report', $report)->exists(), 'shopName' => DB::table('ra_shops')->where('id', $shop)->value('name')]);
    }

    public function star(Request $r, string $report)
    {
        [$shop] = $this->actor($r);
        $this->allowed($r->user(), $shop, $report);
        $row = ['user_id' => $r->user()->id, 'report' => $report];
        if (!DB::table('ra_report_favourites')->where($row)->delete()) DB::table('ra_report_favourites')->insertOrIgnore($row);
        return back();
    }

    private function download(string $format, string $file, string $title, array $data)
    {
        $types = array_column($data['columns'], 1);
        $rows = array_merge([array_column($data['columns'], 0)], array_map(fn ($row) => array_map(R::raw(...), $row, $types), $data['total'] ? array_merge($data['rows'], [$data['total']]) : $data['rows']));
        $head = ['Cache-Control' => 'private, no-store'];
        if ($format === 'csv') return response()->streamDownload(function () use ($rows) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            // Text starting with =, +, - or @ would run as a formula; numbers are left alone.
            foreach ($rows as $row) fputcsv($f, array_map(fn ($v) => is_string($v) && preg_match('/^\s*[=+@\-]/u', $v) ? "'".$v : $v, $row), ',', '"', '');
            fclose($f);
        }, $file.'.csv', $head + ['Content-Type' => 'text/csv; charset=UTF-8']);
        return response()->streamDownload(function () use ($rows, $title, $types) {
            $book = new Spreadsheet();
            $sheet = $book->getActiveSheet()->setTitle(mb_substr($title, 0, 31));
            foreach ($rows as $y => $row) foreach ($row as $x => $v) {
                if ($v === null) continue;
                $sheet->setCellValueExplicit([$x + 1, $y + 1], $v, is_string($v) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
                if ($y && $types[$x] === 'money') $sheet->getStyle([$x + 1, $y + 1])->getNumberFormat()->setFormatCode('#,##0.00');
            }
            $sheet->freezePane('A2');
            foreach (array_keys($rows[0]) as $x) $sheet->getColumnDimensionByColumn($x + 1)->setWidth($x ? 18 : 30);
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, $file.'.xlsx', $head + ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
