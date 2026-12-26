<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $shop->name }} – সেলফ-সার্ভিস প্রিন্ট পোর্টাল | PrintSheba</title>
    <meta name="description" content="{{ $shop->name }} - ডিজিটাল সেলফ-সার্ভিস প্রিন্ট কাউন্টার। ফাইল আপলোড করুন এবং বিকাশ/নগদে বা ক্যাশে স্বয়ংক্রিয় প্রিন্ট নিন।">
    <link rel="canonical" href="{{ url('/print/' . $shop->slug) }}">

    <!-- Open Graph for Social/WhatsApp sharing -->
    <meta property="og:type" content="business.business">
    <meta property="og:title" content="{{ $shop->name }} – সেলফ-সার্ভিস প্রিন্ট কাউন্টার">
    <meta property="og:description" content="মোবাইল থেকে সরাসরি ফাইল পাঠিয়ে মুহূর্তেই প্রিন্ট নিন {{ $shop->name }}-এ।">
    <meta property="og:url" content="{{ url('/print/' . $shop->slug) }}">
    <meta property="og:image" content="{{ asset('icon-512.png') }}">

    <!-- Schema.org LocalBusiness Structured Data -->
    <script type="application/ld+json">
    {
      "@@context": "https://schema.org",
      "@@type": "LocalBusiness",
      "name": "{{ $shop->name }}",
      "url": "{{ url('/print/' . $shop->slug) }}",
      "telephone": "{{ $shop->phone }}",
      "priceRange": "৳১ - ৳২০",
      "description": "{{ $shop->name }} - ডিজিটাল সেলফ-সার্ভিস ক্লাউড প্রিন্ট সেবা।"
    }
    </script>
    <link rel="icon" type="image/svg+xml" href="{{ asset('logo.svg') }}">
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- PDF.js for Instant Client-Side Page Count Detection -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    </script>
    <style>
        body {
            font-family: 'Hind Siliguri', sans-serif;
            background-color: #f8fafc;
        }
        .font-en { font-family: 'Plus Jakarta Sans', sans-serif; }
    </style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-800 pb-16">

    @php
        $isAgentOnline = \App\Models\Printer::where('shop_id', $shop->id)
            ->where('last_heartbeat_at', '>=', now()->subMinutes(3))
            ->exists();
    @endphp

    <!-- Header -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30 shadow-xs">
        <div class="max-w-md mx-auto px-4 h-16 flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <img src="{{ asset('logo.svg') }}" alt="PrintSheba" class="w-9 h-9 rounded-xl shadow-sm">
                <div>
                    <h1 class="text-sm font-black text-slate-900 leading-tight">{{ $shop->name }}</h1>
                    @if($isAgentOnline)
                        <span class="text-[10px] text-emerald-600 font-bold flex items-center gap-1">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                            প্রিন্টার অনলাইন ও প্রস্তুত
                        </span>
                    @else
                        <span class="text-[10px] text-amber-600 font-bold flex items-center gap-1">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                            অটো-প্রিন্টার স্ট্যান্ডবাই (পিসিতে চালু হচ্ছে)
                        </span>
                    @endif
                </div>
            </div>
            <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-slate-100 font-bold text-slate-600 border border-slate-200">
                সেলফ-সার্ভিস
            </span>
        </div>
    </header>

    <div class="max-w-md mx-auto px-4 pt-4 space-y-4">

        @if($shop->has_nid_print)
            <!-- Service Mode Switcher Tabs -->
            <div class="grid grid-cols-2 p-1 bg-slate-200/80 rounded-2xl gap-1 text-xs font-bold text-center">
                <div class="py-2.5 rounded-xl bg-white text-slate-900 shadow-sm flex items-center justify-center gap-1.5 font-black border border-slate-200">
                    <span>📄 সাধারণ ডকুমেন্ট</span>
                </div>
                <a href="{{ route('customer.nid_upload', $shop->slug) }}" class="py-2.5 rounded-xl text-emerald-700 hover:text-emerald-800 hover:bg-emerald-50 transition-all flex items-center justify-center gap-1.5">
                    <span>🪪 এনআইডি প্রিন্ট</span>
                    <span class="px-1.5 py-0.2 rounded-md bg-emerald-100 text-[9px] text-emerald-800">স্মার্ট</span>
                </a>
            </div>

            <!-- Smart NID Promotion Pill -->
            <a href="{{ route('customer.nid_upload', $shop->slug) }}" class="p-3 rounded-2xl bg-gradient-to-r from-emerald-500/10 via-teal-500/10 to-emerald-500/10 border border-emerald-500/30 flex items-center justify-between text-xs hover:border-emerald-500 transition-all">
                <div class="flex items-center gap-2">
                    <span class="text-base">🪪</span>
                    <div>
                        <span class="font-bold text-emerald-950 block">ভোটার আইডি / এনআইডি কার্ড প্রিন্ট করবেন?</span>
                        <span class="text-[10px] text-emerald-700">ছবি তুললে এআই সোজা করে নিখুঁত মাপে বসিয়ে দেবে</span>
                    </div>
                </div>
                <span class="px-2.5 py-1 rounded-xl bg-emerald-600 text-white font-bold text-[10px] shadow-xs shrink-0">
                    ক্লিক করুন →
                </span>
            </a>
        @endif

        @if(session('error_alert'))
            <!-- Flash Error Alert Dialog -->
            <div class="p-4 rounded-2xl bg-rose-50 border border-rose-300 text-rose-900 text-xs flex items-start gap-3 shadow-sm animate-bounce">
                <span class="text-xl leading-none">⚠️</span>
                <div class="space-y-1">
                    <strong class="font-bold text-sm text-rose-800 block">পেমেন্ট ভেরিফিকেশন সতর্কতা</strong>
                    <span class="text-xs text-rose-700 leading-relaxed">{{ session('error_alert') }}</span>
                </div>
            </div>
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    Swal.fire({
                        icon: 'error',
                        title: 'অর্ডারটি পাঠানো যায়নি',
                        text: @js(session('error_alert')),
                        confirmButtonText: 'ঠিক আছে',
                        confirmButtonColor: '#e11d48',
                        background: '#ffffff',
                        customClass: {
                            popup: 'rounded-3xl shadow-2xl border border-slate-200'
                        }
                    });
                });
            </script>
        @endif

        @if($errors->any())
            <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
                @foreach($errors->all() as $error)
                    <p class="font-bold">⚠️ {{ $error }}</p>
                @endforeach
            </div>
        @endif

        @if(!$isAgentOnline)
            <!-- Offline Warning Alert -->
            <div class="p-3.5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-start gap-2.5 shadow-xs">
                <span class="text-base leading-none">⚠️</span>
                <div>
                    <strong class="font-bold block">দোকানের প্রিন্টারটি বর্তমানে অফলাইন বা বন্ধ রয়েছে</strong>
                    <span class="text-[11px] text-amber-700">আপনি অর্ডার দিলে তা কিউতে জমা থাকবে এবং দোকানদার কম্পিউটার অন করলেই প্রিন্ট বের হবে।</span>
                </div>
            </div>
        @endif

        <!-- Intro Banner -->
        <div class="p-4 rounded-3xl bg-gradient-to-r from-slate-900 via-slate-950 to-slate-900 text-white shadow-lg space-y-1 text-center border border-slate-800">
            <h2 class="text-base font-black">মোবাইল থেকে সরাসরি প্রিন্ট</h2>
            <p class="text-[11px] text-slate-300">ফাইল আপলোড করে পেমেন্ট করলেই প্রিন্টারে পেজ বের হবে</p>
        </div>

        <form action="{{ route('customer.submit', $shop->slug) }}" method="POST" enctype="multipart/form-data" id="printForm" class="space-y-5">
            @csrf

            <!-- STEP 1: FILE UPLOAD -->
            <div class="bg-white p-5 rounded-3xl border border-slate-200 shadow-sm space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-900 uppercase tracking-wider flex items-center gap-1.5">
                        <span class="w-5 h-5 rounded-full bg-rose-500 text-white text-[11px] font-bold flex items-center justify-center">১</span>
                        <span>ফাইল নির্বাচন করুন</span>
                    </span>
                    <span class="text-[10px] text-slate-400 font-medium">PDF, Word, JPG, PNG</span>
                </div>

                <div class="relative border-2 border-dashed border-slate-300 rounded-2xl p-6 text-center hover:border-rose-400 transition-colors bg-slate-50/50 cursor-pointer">
                    <input type="file" name="document" id="documentInput" required accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                        class="absolute inset-0 opacity-0 cursor-pointer w-full h-full">
                    
                    <div id="uploadPrompt" class="space-y-2 pointer-events-none">
                        <div class="w-12 h-12 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center mx-auto text-xl shadow-xs">
                            📄
                        </div>
                        <div class="text-xs font-bold text-slate-800">
                            ফাইল সিলেক্ট করতে এখানে চাপুন
                        </div>
                        <div class="text-[10px] text-slate-400">
                            PDF দিলে পেজ সংখ্যা নিজে নিজেই গুনে নেবে
                        </div>
                    </div>

                    <div id="fileInfo" class="hidden space-y-1">
                        <span class="text-sm font-bold text-emerald-600 block truncate" id="fileNameText">Document.pdf</span>
                        <span class="text-[11px] text-slate-500 block" id="fileSizeText"></span>
                        <div id="pageDetectBadge" class="hidden inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-md border border-emerald-200 mt-1">
                            <span>✓</span> <span id="detectedPagesText">পেজ সংখ্যা ডিটেক্ট হয়েছে</span>
                        </div>
                    </div>
                </div>

                <!-- Interactive Document Preview Card -->
                <div id="previewCard" class="hidden rounded-2xl bg-slate-900 border border-slate-800 p-3.5 space-y-2">
                    <div class="flex items-center justify-between text-xs pb-2 border-b border-slate-800">
                        <span class="font-bold text-slate-200 flex items-center gap-1.5">
                            <span>👁️</span> <span>ডকুমেন্ট প্রিভিউ (১ম পেজ)</span>
                        </span>
                        <span id="previewPageIndicator" class="text-[10px] font-mono px-2 py-0.5 rounded-full bg-slate-800 text-slate-300 font-bold border border-slate-700"></span>
                    </div>
                    <div class="flex justify-center items-center bg-slate-950 rounded-xl p-2 min-h-[140px] max-h-[300px] overflow-hidden">
                        <div id="previewSpinner" class="hidden text-xs text-slate-400 flex items-center gap-2">
                            <span class="animate-spin text-base">⏳</span> প্রিভিউ তৈরি হচ্ছে...
                        </div>
                        <canvas id="pdfPreviewCanvas" class="hidden max-h-[280px] w-auto rounded-lg shadow-md border border-slate-800"></canvas>
                        <img id="imagePreviewImg" class="hidden max-h-[280px] w-auto rounded-lg shadow-md object-contain" alt="File Preview">
                    </div>
                </div>
            </div>

            <!-- STEP 2: PRINT PREFERENCES -->
            <div class="bg-white p-5 rounded-3xl border border-slate-200 shadow-sm space-y-4">
                <span class="text-xs font-bold text-slate-900 uppercase tracking-wider flex items-center gap-1.5">
                    <span class="w-5 h-5 rounded-full bg-purple-600 text-white text-[11px] font-bold flex items-center justify-center">২</span>
                    <span>প্রিন্ট সেটিংস</span>
                </span>

                <!-- Mode: B&W Laser vs Photocopier Machine vs Color -->
                @php
                    $hasBw = (bool)($shop->has_bw_print ?? true);
                    $hasPhotocopy = (bool)($shop->has_photocopier ?? false);
                    $hasColor = (bool)($shop->has_color_print ?? false);
                    $modeCount = ($hasBw ? 1 : 0) + ($hasPhotocopy ? 1 : 0) + ($hasColor ? 1 : 0);
                    $defaultMode = $hasBw ? 'bw' : ($hasPhotocopy ? 'photocopy' : ($hasColor ? 'color' : 'bw'));
                @endphp

                @if($modeCount > 1)
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-2">প্রিন্ট মোড / মেশিন নির্বাচন করুন:</label>
                    <div class="grid grid-cols-1 sm:grid-cols-{{ min($modeCount, 3) }} gap-2.5">
                        @if($hasBw)
                        <label class="border-2 border-slate-200 rounded-2xl p-3 flex items-center justify-between cursor-pointer has-[:checked]:border-slate-900 has-[:checked]:bg-slate-50 transition-all">
                            <div>
                                <span class="text-xs font-bold text-slate-900 block">⚪⚫ সাদাকালো লেজার</span>
                                <span class="text-[10px] text-slate-500 font-medium">৳{{ $shop->rate_bw_single }}/পেজ</span>
                            </div>
                            <input type="radio" name="color_mode" value="bw" {{ $defaultMode === 'bw' ? 'checked' : '' }} class="accent-slate-900 rate-trigger">
                        </label>
                        @endif

                        @if($hasPhotocopy)
                        <label class="border-2 border-slate-200 rounded-2xl p-3 flex items-center justify-between cursor-pointer has-[:checked]:border-amber-500 has-[:checked]:bg-amber-50/40 transition-all">
                            <div>
                                <span class="text-xs font-bold text-amber-900 block">📠 ফটোকপি (সাশ্রয়ী)</span>
                                <span class="text-[10px] text-amber-700 font-bold">৳{{ $shop->rate_photocopy_single }}/পেজ</span>
                            </div>
                            <input type="radio" name="color_mode" value="photocopy" {{ $defaultMode === 'photocopy' ? 'checked' : '' }} class="accent-amber-500 rate-trigger">
                        </label>
                        @endif

                        @if($hasColor)
                        <label class="border-2 border-slate-200 rounded-2xl p-3 flex items-center justify-between cursor-pointer has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50/30 transition-all">
                            <div>
                                <span class="text-xs font-bold text-slate-900 block">🎨 রঙিন (Color)</span>
                                <span class="text-[10px] text-rose-600 font-medium">৳{{ $shop->rate_color_single }}/পেজ</span>
                            </div>
                            <input type="radio" name="color_mode" value="color" {{ $defaultMode === 'color' ? 'checked' : '' }} class="accent-rose-500 rate-trigger">
                        </label>
                        @endif
                    </div>
                </div>
                @else
                    <input type="hidden" name="color_mode" value="{{ $defaultMode }}">
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between text-xs">
                        @if($defaultMode === 'photocopy')
                            <span class="font-bold text-slate-700">প্রিন্ট মোড: 📠 ফটোকপি মেশিন (সাশ্রয়ী)</span>
                            <span class="text-[11px] font-bold text-amber-600">৳{{ $shop->rate_photocopy_single }}/পেজ</span>
                        @elseif($defaultMode === 'color')
                            <span class="font-bold text-slate-700">কালার মোড: 🎨 রঙিন (Color)</span>
                            <span class="text-[11px] font-bold text-rose-600">৳{{ $shop->rate_color_single }}/পেজ</span>
                        @else
                            <span class="font-bold text-slate-700">কালার মোড: ⚪⚫ সাদাকালো লেজার</span>
                            <span class="text-[11px] font-bold text-slate-500">৳{{ $shop->rate_bw_single }}/পেজ</span>
                        @endif
                    </div>
                @endif

                <!-- Hidden Full Document Page Count -->
                <input type="hidden" id="docTotalPages" name="doc_total_pages" value="1">

                <!-- Page count & copies -->
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-bold text-slate-700">প্রিন্ট পেজ:</label>
                            <span class="text-[9px] text-emerald-600 font-bold" id="autoCountNotice"></span>
                        </div>
                        <input type="number" id="totalPages" name="total_pages" value="1" min="1" max="500" required 
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm font-bold text-center rate-trigger">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">কপি সংখ্যা (Copies):</label>
                        <input type="number" id="copies" name="copies" value="1" min="1" max="100" required 
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm font-bold text-center rate-trigger">
                    </div>
                </div>

                <!-- Custom Page Range Selection Option -->
                <div id="pageRangeSelectorContainer" class="pt-2 border-t border-slate-100 space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-bold text-slate-700">পেজ নির্বাচন:</label>
                        <span id="rangeBadge" class="hidden text-[10px] font-bold px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800"></span>
                    </div>
                    <div class="grid grid-cols-2 gap-2 text-xs">
                        <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer has-[:checked]:border-slate-900 has-[:checked]:bg-slate-50 transition-all">
                            <input type="radio" name="page_choice" value="all" checked class="accent-slate-900" onchange="togglePageChoice(false)">
                            <span class="font-bold text-slate-800">সব পেজ (All)</span>
                        </label>
                        <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50/40 transition-all">
                            <input type="radio" name="page_choice" value="custom" class="accent-rose-500" onchange="togglePageChoice(true)">
                            <span class="font-bold text-slate-800">কাস্টম পেজ রেঞ্জ</span>
                        </label>
                    </div>

                    <div id="customRangeBox" class="hidden pt-1.5 space-y-1.5">
                        <input type="text" id="pageRangeInput" name="page_range" placeholder="উদাঃ 1-5, 8, 11-14" 
                            class="w-full px-3.5 py-2.5 rounded-xl border border-rose-300 bg-rose-50/20 text-xs font-mono font-bold text-slate-900 focus:outline-none focus:border-rose-500"
                            oninput="handleCustomRangeInput()">
                        <span class="text-[10px] text-slate-500 block leading-tight">
                            💡 নির্দিষ্ট পেজ কমা (,) ও ড্যাশ (-) দিয়ে লিখুন। যেমন: <b>১-৩, ৫, ৮</b> লিখলে মোট ৫টি পেজ প্রিন্ট হবে।
                        </span>
                    </div>
                </div>

                <!-- Duplex / Both side checkbox (Only if Shop has Duplex enabled) -->
                @if($shop->has_duplex_print)
                <label class="flex items-center gap-2.5 p-3 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                    <input type="checkbox" name="is_duplex" id="isDuplex" class="rounded accent-rose-500 rate-trigger">
                    <div class="text-xs">
                        <span class="font-bold text-slate-800">এপিঠ-ওপিঠ (Duplex) প্রিন্ট</span>
                        <span class="text-[10px] text-slate-500 block">একই কাগজের দুই পাশে প্রিন্ট হবে</span>
                    </div>
                </label>
                @else
                    <input type="hidden" name="is_duplex" id="isDuplex" value="0">
                @endif
            </div>

            <!-- STEP 3: LIVE BILL & PAYMENT -->
            <div class="bg-white p-5 rounded-3xl border border-slate-200 shadow-sm space-y-4">
                <span class="text-xs font-bold text-slate-900 uppercase tracking-wider flex items-center gap-1.5">
                    <span class="w-5 h-5 rounded-full bg-emerald-500 text-white text-[11px] font-bold flex items-center justify-center">৩</span>
                    <span>বিল ও পেমেন্ট</span>
                </span>

                <!-- Total Bill Highlight -->
                <div class="p-4 rounded-2xl bg-slate-900 text-white flex items-center justify-between shadow-inner">
                    <div>
                        <span class="text-[10px] uppercase font-bold text-slate-400 block">সর্বমোট প্রদেয় বিল</span>
                        <span class="text-xs text-slate-300">১০০% ক্যাশলেস প্রিন্ট</span>
                    </div>
                    <div class="text-3xl font-black text-emerald-400 font-en" id="billDisplay">
                        ৳ 3.00
                    </div>
                </div>

                <!-- Payment Methods -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-2">পেমেন্ট মেথড নির্বাচন করুন:</label>
                    <div class="space-y-2">
                        @if($shop->bkash_number)
                            <label class="border-2 border-slate-200 rounded-2xl p-3 flex items-center justify-between cursor-pointer has-[:checked]:border-pink-500 has-[:checked]:bg-pink-50/20">
                                <div class="flex items-center gap-2.5">
                                    <span class="text-base">💳</span>
                                    <div>
                                        <span class="text-xs font-bold text-slate-900 block">বিকাশ সেন্ড মানি (bKash)</span>
                                        <span class="text-[11px] font-mono text-pink-600 font-bold">{{ $shop->bkash_number }}</span>
                                    </div>
                                </div>
                                <input type="radio" name="payment_method" value="bkash" checked class="accent-pink-500">
                            </label>
                        @endif

                        @if($shop->nagad_number)
                            <label class="border-2 border-slate-200 rounded-2xl p-3 flex items-center justify-between cursor-pointer has-[:checked]:border-amber-500 has-[:checked]:bg-amber-50/20">
                                <div class="flex items-center gap-2.5">
                                    <span class="text-base">💳</span>
                                    <div>
                                        <span class="text-xs font-bold text-slate-900 block">নগদ সেন্ড মানি (Nagad)</span>
                                        <span class="text-[11px] font-mono text-amber-600 font-bold">{{ $shop->nagad_number }}</span>
                                    </div>
                                </div>
                                <input type="radio" name="payment_method" value="nagad" class="accent-amber-500">
                            </label>
                        @endif

                        <label class="border-2 border-slate-200 rounded-2xl p-3 flex items-center justify-between cursor-pointer has-[:checked]:border-slate-800 has-[:checked]:bg-slate-50">
                            <div class="flex items-center gap-2.5">
                                <span class="text-base">💵</span>
                                <div>
                                    <span class="text-xs font-bold text-slate-900 block">কাউন্টারে নগদ ক্যাশ দেব</span>
                                    <span class="text-[10px] text-slate-500">দোকানদার ভেরিফাই করলে প্রিন্ট হবে</span>
                                </div>
                            </div>
                            <input type="radio" name="payment_method" value="cash" class="accent-slate-800">
                        </label>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">বিকাশ / নগদ TrxID (যদি সেন্ড করে থাকেন):</label>
                    <input type="text" name="payment_trx_id" 
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-mono uppercase focus:outline-none focus:border-rose-500"
                        placeholder="যেমন: BKH92810X">
                </div>

                <!-- Remote Pickup / Envelope Reference -->
                <div class="p-3.5 rounded-2xl bg-amber-500/10 border border-amber-300 space-y-1.5">
                    <div class="flex items-center justify-between">
                        <label class="block text-xs font-black text-amber-950 flex items-center gap-1.5">
                            <span>🏷️ খামের রেফারেন্স / গ্রাহক কোড (ঐচ্ছিক):</span>
                        </label>
                        <span class="text-[10px] text-amber-700 font-bold">দূর/বাসা থেকে অর্ডারের জন্য</span>
                    </div>
                    <input type="text" name="pickup_reference" 
                        class="w-full px-3 py-2 rounded-xl bg-white border border-amber-300 text-xs font-bold text-slate-900 focus:outline-none focus:border-amber-500"
                        placeholder="যেমন: খাম নং ৫ / সুমন (বাসা থেকে অর্ডার)">
                    <span class="text-[10px] text-amber-800 block leading-tight">
                        বাসা বা দূর থেকে অর্ডার দিলে এখানে নাম বা রেফারেন্স লিখে দিন। দোকানদার পেজ প্রিন্ট করে এই নাম/কোড লিখে খামে রাখবেন।
                    </span>
                </div>
            </div>

            <!-- SUBMIT BUTTON -->
            <button type="submit" class="w-full py-4 rounded-2xl bg-gradient-to-r from-rose-500 via-pink-500 to-rose-600 hover:from-rose-600 hover:to-pink-600 text-white font-black text-sm shadow-xl shadow-rose-500/30 transition-all active:scale-95 flex items-center justify-center gap-2 cursor-pointer">
                <span>🖨️ প্রিন্ট অর্ডার পাঠান →</span>
            </button>
        </form>

        <div class="text-center text-[10px] text-slate-400">
            🔒 ১০০% প্রাইভেসি: প্রিন্ট হওয়া মাত্রই ফাইল পার্মানেন্টলি ডিলিট হয়ে যায়
        </div>
    </div>

    <!-- Live Calculator & PDF Page Auto-Counter Script -->
    <script>
        const rateBwSingle = {{ $shop->rate_bw_single }};
        const rateBwDouble = {{ $shop->rate_bw_double }};
        const ratePhotocopySingle = {{ $shop->rate_photocopy_single ?? 2.00 }};
        const ratePhotocopyDouble = {{ $shop->rate_photocopy_double ?? 3.00 }};
        const rateColorSingle = {{ $shop->rate_color_single }};
        const rateColorDouble = {{ $shop->rate_color_double }};

        function calculateBill() {
            const pages = parseInt(document.getElementById('totalPages')?.value) || 1;
            const copies = parseInt(document.getElementById('copies')?.value) || 1;
            const duplexElem = document.getElementById('isDuplex');
            const isDuplex = duplexElem ? (duplexElem.type === 'checkbox' ? duplexElem.checked : false) : false;
            const colorMode = document.querySelector('input[name="color_mode"]:checked')?.value || document.querySelector('input[name="color_mode"]')?.value || 'bw';

            let unit = 0;
            if (colorMode === 'photocopy') {
                unit = isDuplex ? (ratePhotocopyDouble / 2) : ratePhotocopySingle;
            } else if (colorMode === 'bw') {
                unit = isDuplex ? (rateBwDouble / 2) : rateBwSingle;
            } else {
                unit = isDuplex ? (rateColorDouble / 2) : rateColorSingle;
            }
            const total = pages * unit * copies;

            document.getElementById('billDisplay').innerText = '৳ ' + total.toFixed(2);
        }

        document.querySelectorAll('.rate-trigger').forEach(el => {
            el.addEventListener('input', calculateBill);
            el.addEventListener('change', calculateBill);
        });

        // Page Range Mode Handler
        let detectedDocPages = 1;

        function togglePageChoice(isCustom) {
            const rangeBox = document.getElementById('customRangeBox');
            const rangeInput = document.getElementById('pageRangeInput');
            const rangeBadge = document.getElementById('rangeBadge');
            const totalPagesInput = document.getElementById('totalPages');

            if (isCustom) {
                rangeBox.classList.remove('hidden');
                handleCustomRangeInput();
            } else {
                rangeBox.classList.add('hidden');
                rangeInput.value = '';
                rangeBadge.classList.add('hidden');
                totalPagesInput.value = detectedDocPages;
                calculateBill();
            }
        }

        function handleCustomRangeInput() {
            // Bengali digits are accepted too, as on the server.
            const val = document.getElementById('pageRangeInput').value.trim()
                .replace(/[০-৯]/g, d => d.charCodeAt(0) - 0x09E6).replace(/[–—]/g, '-');
            const rangeBadge = document.getElementById('rangeBadge');
            const totalPagesInput = document.getElementById('totalPages');

            if (!val) {
                totalPagesInput.value = detectedDocPages;
                rangeBadge.classList.add('hidden');
                calculateBill();
                return;
            }

            // Parse range: e.g. "1-5, 8, 10-12"
            const parts = val.split(',');
            const pageSet = new Set();
            for (let part of parts) {
                part = part.trim();
                if (part.includes('-')) {
                    const sub = part.split('-');
                    if (sub.length === 2) {
                        const start = Math.max(1, parseInt(sub[0]) || 0);
                        const end = Math.min(detectedDocPages, parseInt(sub[1]) || 0);
                        if (start <= end) {
                            for (let i = start; i <= end; i++) pageSet.add(i);
                        }
                    }
                } else {
                    const p = parseInt(part);
                    if (p >= 1 && p <= detectedDocPages) {
                        pageSet.add(p);
                    }
                }
            }

            const count = pageSet.size > 0 ? pageSet.size : 1;
            totalPagesInput.value = count;
            rangeBadge.classList.remove('hidden');
            rangeBadge.innerText = `নির্বাচিত মোট ${count} পেজ`;
            calculateBill();
        }

        // File upload UI change, Document Preview & Automatic Page Counting
        const fileInput = document.getElementById('documentInput');
        fileInput.addEventListener('change', async (e) => {
            const file = e.target.files[0];
            if (file) {
                document.getElementById('uploadPrompt').classList.add('hidden');
                document.getElementById('fileInfo').classList.remove('hidden');
                document.getElementById('fileNameText').innerText = file.name;
                document.getElementById('fileSizeText').innerText = (file.size / (1024 * 1024)).toFixed(2) + ' MB';

                const previewCard = document.getElementById('previewCard');
                const previewSpinner = document.getElementById('previewSpinner');
                const previewCanvas = document.getElementById('pdfPreviewCanvas');
                const previewImg = document.getElementById('imagePreviewImg');
                const pageIndicator = document.getElementById('previewPageIndicator');

                previewCard.classList.remove('hidden');
                previewSpinner.classList.remove('hidden');
                previewCanvas.classList.add('hidden');
                previewImg.classList.add('hidden');

                // Check if file is PDF for preview & page count
                if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
                    try {
                        const fileReader = new FileReader();
                        fileReader.onload = async function() {
                            const typedarray = new Uint8Array(this.result);
                            const pdf = await pdfjsLib.getDocument(typedarray).promise;
                            const numPages = pdf.numPages;
                            detectedDocPages = numPages;
                            document.getElementById('docTotalPages').value = numPages;

                            if (numPages > 0) {
                                document.getElementById('totalPages').value = numPages;
                                document.getElementById('pageDetectBadge').classList.remove('hidden');
                                document.getElementById('detectedPagesText').innerText = `স্বয়ংক্রিয়ভাবে মোট ${numPages} পেজ ডিটেক্ট হয়েছে`;
                                document.getElementById('autoCountNotice').innerText = `(মোট ${numPages} পেজ)`;
                                pageIndicator.innerText = `মোট ${numPages} পেজ`;
                                calculateBill();
                            }

                            // Render Page 1 to canvas
                            try {
                                const page = await pdf.getPage(1);
                                const viewport = page.getViewport({ scale: 1.0 });
                                const desiredWidth = 280;
                                const scale = desiredWidth / viewport.width;
                                const scaledViewport = page.getViewport({ scale: scale });

                                previewCanvas.width = scaledViewport.width;
                                previewCanvas.height = scaledViewport.height;

                                const renderContext = {
                                    canvasContext: previewCanvas.getContext('2d'),
                                    viewport: scaledViewport
                                };
                                await page.render(renderContext).promise;

                                previewSpinner.classList.add('hidden');
                                previewCanvas.classList.remove('hidden');
                            } catch (renderErr) {
                                previewSpinner.innerText = '✓ PDF ফাইল প্রস্তুত (প্রিভিউ এভেইলেবল নয়)';
                            }
                        };
                        fileReader.readAsArrayBuffer(file);
                    } catch (err) {
                        console.log('PDF Page count fallback:', err);
                        previewSpinner.innerText = '✓ ফাইল আপলোড সম্পন্ন';
                    }
                } else if (file.type.startsWith('image/')) {
                    // Image preview
                    detectedDocPages = 1;
                    document.getElementById('docTotalPages').value = 1;
                    document.getElementById('totalPages').value = 1;
                    document.getElementById('pageDetectBadge').classList.add('hidden');
                    document.getElementById('autoCountNotice').innerText = '';
                    pageIndicator.innerText = '১ পেজ (ছবি)';

                    const imgReader = new FileReader();
                    imgReader.onload = function(evt) {
                        previewImg.src = evt.target.result;
                        previewSpinner.classList.add('hidden');
                        previewImg.classList.remove('hidden');
                    };
                    imgReader.readAsDataURL(file);
                    calculateBill();
                } else {
                    // Word or other documents: the customer types the number of pages
                    detectedDocPages = 1;
                    document.getElementById('docTotalPages').value = '';
                    document.getElementById('pageDetectBadge').classList.add('hidden');
                    document.getElementById('autoCountNotice').innerText = '';
                    pageIndicator.innerText = 'ডকুমেন্ট ফাইল';
                    previewSpinner.innerText = '📄 ওয়ার্ড ডকুমেন্ট প্রস্তুত';
                    calculateBill();
                }
            }
        });

        calculateBill();
    </script>
</body>
</html>
