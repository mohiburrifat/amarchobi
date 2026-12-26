<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\IpPlace;
use App\Models\Photo;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function login()
    {
        return Auth::check() ? redirect()->route('admin.visitors') : view('admin.login');
    }

    public function enter(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (! Auth::attempt($data)) {
            return back()->withErrors(['email' => 'That email and password do not match'])->onlyInput('email');
        }
        $request->session()->regenerate();

        return redirect()->intended(route('admin.visitors'));
    }

    public function leave(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function visits(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $like = '%'.addcslashes($q, '%_\\').'%';

        return Visit::query()->with('place')
            ->withExists(['batch as has_batch'])
            ->when($q !== '', fn ($v) => $v->where(fn ($w) => $w
                ->where('ip', 'like', $like)
                ->orWhere('browser', 'like', $like)
                ->orWhere('system', 'like', $like)
                ->orWhereHas('place', fn ($p) => $p->where('city', 'like', $like)->orWhere('region', 'like', $like)->orWhere('country', 'like', $like))))
            ->when(in_array($request->query('device'), ['Phone', 'Tablet', 'Computer', 'Bot'], true), fn ($v) => $v->where('device', $request->query('device')))
            ->orderByDesc('id');
    }

    public function visitors(Request $request)
    {
        $people = fn ($from, $to = null) => Visit::where('device', '!=', 'Bot')->where('created_at', '>=', $from)
            ->when($to, fn ($v) => $v->where('created_at', '<', $to))->distinct()->count('ip');
        $days = Visit::where('device', '!=', 'Bot')->where('created_at', '>=', today()->subDays(13))
            ->groupBy('d')->selectRaw('DATE(created_at) d, COUNT(DISTINCT ip) n')->pluck('n', 'd');
        $chart = collect(range(13, 0))->map(fn ($i) => today()->subDays($i))
            ->map(fn ($d) => ['day' => $d, 'n' => (int) ($days[$d->toDateString()] ?? 0)]);
        $waiting = Batch::where('status', 'queued')->oldest('updated_at')->first();

        return view('admin.visitors', [
            'visits' => $this->visits($request)->simplePaginate(50)->withQueryString(),
            'today' => $people(today()),
            'yesterday' => $people(today()->subDay(), today()),
            'cleaned' => Photo::where('status', 'cleaned')->where('updated_at', '>=', now()->subDays(7))->count(),
            'sets' => Batch::where('created_at', '>=', now()->subDays(7))->where('status', '!=', 'open')->count(),
            'stored' => (int) Photo::whereHas('batch', fn ($b) => $b->whereNull('files_deleted_at'))->sum('bytes'),
            'chart' => $chart,
            'places' => Visit::join('ip_places', 'ip_places.ip', '=', 'visits.ip')->where('visits.created_at', '>=', today()->subDays(13))
                ->groupBy('city', 'country')->orderByDesc('n')->limit(6)
                ->get(['city', 'country', DB::raw('COUNT(DISTINCT visits.ip) n')]),
            'stuck' => $waiting && $waiting->updated_at->lt(now()->subMinutes(2)) && ! Batch::where('status', 'working')->exists() ? $waiting : null,
        ]);
    }

    public function address(Request $request)
    {
        $ip = (string) $request->query('ip');
        abort_unless(filter_var($ip, FILTER_VALIDATE_IP), 404);
        $visits = Visit::where('ip', $ip)->orderByDesc('id')->limit(200)->get();
        abort_if($visits->isEmpty(), 404);

        return view('admin.address', [
            'ip' => $ip,
            'place' => IpPlace::find($ip),
            'visits' => $visits,
            'batches' => Batch::where('ip', $ip)->where('status', '!=', 'open')->withCount([
                'photos', 'photos as cleaned_count' => fn ($p) => $p->where('status', 'cleaned'),
            ])->orderByDesc('id')->limit(100)->get(),
        ]);
    }

    public function export(Request $request)
    {
        // A cell that starts with = + - or @ runs as a formula in Excel, and visitors choose their own user agent
        $safe = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($request, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Time', 'IP', 'City', 'Region', 'Country', 'Network', 'Device', 'System', 'Browser', 'Page', 'Came from', 'User agent'], ',', '"', '');
            foreach ($this->visits($request)->lazy(500) as $v) {
                fputcsv($out, array_map($safe, [$v->created_at, $v->ip, $v->place?->city, $v->place?->region, $v->place?->country, $v->place?->network, $v->device, $v->system, $v->browser, $v->path, $v->referrer, $v->user_agent]), ',', '"', '');
            }
            fclose($out);
        }, 'visitors-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
