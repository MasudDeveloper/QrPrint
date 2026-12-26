@extends('layouts.admin')

@section('title', 'যোগাযোগ বার্তা – সুপার এডমিন')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-black text-white">✉️ যোগাযোগ বার্তা</h1>
        <p class="text-xs sm:text-sm text-slate-400">ওয়েবসাইটের যোগাযোগ ফর্ম থেকে আসা বার্তা</p>
    </div>

    <div class="bg-slate-900/80 rounded-3xl border border-slate-800 shadow-xl divide-y divide-slate-800/80">
        @forelse($messages as $message)
            <div class="p-5 space-y-1.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-sm font-bold text-white">{{ $message->name }}</span>
                    <span class="text-[11px] text-slate-500">{{ $message->created_at->format('d M, Y h:i A') }}</span>
                </div>
                <a href="tel:{{ $message->phone }}" class="text-xs font-mono text-emerald-400">{{ $message->phone }}</a>
                <p class="text-xs text-slate-300 whitespace-pre-line break-words">{{ $message->message }}</p>
            </div>
        @empty
            <p class="px-6 py-8 text-center text-xs text-slate-500">এখনো কোনো বার্তা আসেনি</p>
        @endforelse
    </div>

    {{ $messages->links() }}
</div>
@endsection
