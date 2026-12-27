@extends('layouts.admin')

@section('title', 'Log Aktivitas — Admin OSIA')
@section('header', 'Log Aktivitas Admin & Panitia')

@section('content')
<div class="glass-card rounded-3xl p-5 mb-5">
    <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5">
        <select name="user_id" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Pengguna</option>
            @foreach ($users as $u)
                <option value="{{ $u->id }}" {{ request('user_id') == $u->id ? 'selected' : '' }}>
                    {{ $u->name }} ({{ $u->email }})
                </option>
            @endforeach
        </select>

        <select name="action" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Aksi</option>
            @foreach ($actions as $act)
                <option value="{{ $act }}" {{ request('action') === $act ? 'selected' : '' }}>{{ $act }}</option>
            @endforeach
        </select>

        <input type="date" name="date_from" value="{{ request('date_from') }}"
               class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs"
               title="Dari Tanggal">

        <input type="date" name="date_to" value="{{ request('date_to') }}"
               class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs"
               title="Sampai Tanggal">

        <div class="flex gap-2">
            <button type="submit" class="btn-osia-navy flex-1 rounded-xl px-4 py-2 text-xs font-bold cursor-pointer">
                Filter
            </button>
            <a href="{{ route('admin.audit-logs.index') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                Reset
            </a>
        </div>
    </form>
</div>

<div class="glass-card rounded-3xl overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead>
                <tr class="text-xs uppercase text-slate-500 bg-slate-50/70 border-b border-slate-200">
                    <th class="px-4 py-3.5">Waktu (WIB)</th>
                    <th class="px-4 py-3.5">Pengguna</th>
                    <th class="px-4 py-3.5">Aksi</th>
                    <th class="px-4 py-3.5">Target</th>
                    <th class="px-4 py-3.5">Detail</th>
                    <th class="px-4 py-3.5">IP Address</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white/60">
                @forelse ($logs as $log)
                    <tr>
                        <td class="px-4 py-3 text-xs text-slate-600 whitespace-nowrap tabular-nums">
                            {{ $log->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB
                        </td>
                        <td class="px-4 py-3 text-xs">
                            <div class="font-semibold text-[#041E4E]">{{ $log->user_name ?: ($log->user?->name ?? 'Tamu / Sistem') }}</div>
                            @if ($log->user?->email)
                                <div class="text-slate-400">{{ $log->user->email }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs">
                            <span class="px-2.5 py-1 rounded-full bg-sky-100 text-[#041E4E] font-bold">{{ $log->action }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600">
                            @if ($log->auditable_type)
                                {{ class_basename($log->auditable_type) }} #{{ $log->auditable_id }}
                            @else
                                &ndash;
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600 max-w-md">
                            @if (!empty($log->details))
                                <code class="text-[11px] bg-slate-100 px-2 py-1 rounded-lg block overflow-x-auto">{{ json_encode($log->details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code>
                            @else
                                &ndash;
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-500 whitespace-nowrap tabular-nums">
                            {{ $log->ip_address ?: '-' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-5 py-10 text-center text-slate-500">Belum ada catatan aktivitas.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if ($logs->hasPages())
    <div class="mt-4">
        {{ $logs->links() }}
    </div>
@endif
@endsection
