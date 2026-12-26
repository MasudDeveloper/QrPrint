<!DOCTYPE html>
<html lang="bn" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>অফিসের জন্য PrintSheba – যার যার ডেস্ক থেকে প্রিন্ট ও কাগজের হিসাব</title>
    <meta name="description" content="অফিসের কর্মীরা নিজের কম্পিউটার বা মোবাইল থেকে সরাসরি অফিসের প্রিন্টারে প্রিন্ট দেবেন। কে কত প্রিন্ট করলেন, তার রিপোর্ট পাবেন। ৭ দিন ফ্রি, এরপর মাসে ৳৪৯৯ থেকে।">
    <link rel="canonical" href="{{ route('office') }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ route('office') }}">
    <meta property="og:title" content="অফিসের জন্য PrintSheba">
    <meta property="og:description" content="যার যার ডেস্ক থেকে প্রিন্ট, আর কাগজের পুরো হিসাব। ৭ দিন ফ্রি।">
    <meta property="og:image" content="{{ asset('icon-512.png') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('logo.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Hind Siliguri', sans-serif; background: #fafafa; color: #0f172a; }
        .font-en { font-family: 'Plus Jakarta Sans', 'Hind Siliguri', sans-serif; }
    </style>
</head>
@php
    $startUrl = auth()->check() ? route('shop.dashboard') : route('register', ['type' => 'office']);
    $planUrl = fn ($plan) => auth()->check() ? route('shop.subscription', ['plan' => $plan]) : route('register', ['type' => 'office']);
    $steps = [
        ['প্রিন্টারের পিসিতে সফটওয়্যার', 'প্রিন্টার যে উইন্ডোজ কম্পিউটারে লাগানো, শুধু সেটাতে আমাদের ছোট সফটওয়্যারটা চালান।'],
        ['QR পোস্টার বা লিংক দিন', 'প্রিন্টারের পাশে অফিসের QR পোস্টার লাগান, অথবা কর্মীদের লিংকটা পাঠিয়ে দিন।'],
        ['কর্মীরা প্রিন্ট দেবেন', 'ফাইল আর নিজের নাম দিলেই কাজ শেষ। অ্যাপ বা আলাদা অ্যাকাউন্ট লাগে না।'],
    ];
    $benefits = [
        ['যার যার ডেস্ক থেকে প্রিন্ট', 'পেনড্রাইভ নিয়ে ঘোরা বা অন্যের পিসি ধার নেওয়া লাগে না।'],
        ['কে কী প্রিন্ট করলেন, দেখা যায়', 'প্রতিটা প্রিন্টের পাশে নাম, ফাইল, পাতা আর সময় লেখা থাকে।'],
        ['কাগজের হিসাব', 'আজ, এই সপ্তাহ বা এই মাসে কত কাগজ গেল, রিপোর্টে দেখুন। এক্সেলেও নামানো যায়।'],
        ['রঙিন ও সাদাকালো আলাদা', 'প্রিন্ট দেওয়ার সময় বেছে নেওয়া যায়, রিপোর্টেও আলাদা দেখা যায়।'],
    ];
    $plans = [
        ['অফিস বেসিক', '৳ ৪৯৯', '/ মাস', ['কর্মীদের আনলিমিটেড প্রিন্ট', '১টি প্রিন্টার', 'কাগজ ব্যবহারের রিপোর্ট'], 'office_basic_monthly', false],
        ['অফিস বেসিক (১ বছর)', '৳ ৪,৫০০', '/ বছর', ['মাসিক প্যাকেজের সবকিছু', 'বছরে ৳১,৪৮৮ সাশ্রয়', 'ফোন ও রিমোট সাপোর্ট'], 'office_basic_yearly', true],
        ['কর্পোরেট প্রো', '৳ ৮,৯৯৯', '/ বছর', ['একাধিক প্রিন্টার', 'আনলিমিটেড কর্মী', 'কাগজ ব্যবহারের রিপোর্ট'], 'office_corporate_yearly', false],
    ];
    $faqs = [
        ['প্রিন্টারের কম্পিউটার কি চালু রাখতে হবে?', 'হ্যাঁ। প্রিন্টারের কম্পিউটার চালু থাকতে হবে, আর তাতে ইন্টারনেট থাকতে হবে।'],
        ['কর্মীদের কি টাকা দিতে হয়?', 'না। অফিস মোডে কর্মীদের কোনো পেমেন্ট নেই, ফাইল দিলেই প্রিন্ট শুরু হয়।'],
        ['কোন ধরনের ফাইল দেওয়া যায়?', 'PDF, Word, JPG আর PNG।'],
    ];
@endphp
<body>
    @include('partials.header')

    <main>
        <section class="px-4 sm:px-6 lg:px-8 pt-10 pb-14 lg:pt-16 lg:pb-20">
            <div class="max-w-6xl mx-auto grid lg:grid-cols-2 gap-12 items-center">
                <div class="space-y-6">
                    <span class="inline-block px-4 py-1.5 rounded-full bg-indigo-100 text-indigo-800 text-sm font-bold">অফিসের জন্য</span>
                    <h1 class="text-4xl sm:text-5xl font-bold leading-[1.35] text-slate-950">যার যার ডেস্ক থেকে প্রিন্ট, <span class="text-indigo-600">কাগজের পুরো হিসাব</span></h1>
                    <p class="text-base sm:text-lg text-slate-600 leading-relaxed">কর্মীরা নিজের কম্পিউটার বা মোবাইল থেকে ফাইল দেবেন, অফিসের প্রিন্টার থেকে কাগজ বের হবে। কে কী প্রিন্ট করলেন, আপনি রিপোর্টে দেখবেন।</p>
                    <div class="flex flex-col sm:flex-row gap-3">
                        <a href="{{ $startUrl }}" class="px-7 py-4 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-base text-center transition-colors">{{ auth()->check() ? 'ড্যাশবোর্ডে যান' : '৭ দিন ফ্রি চালিয়ে দেখুন' }}</a>
                        <a href="#office-pricing" class="px-7 py-4 rounded-2xl bg-white hover:bg-indigo-50 border border-slate-300 text-slate-800 font-bold text-base text-center transition-colors">প্যাকেজের দাম দেখুন</a>
                    </div>
                </div>

                <!-- Sample of the usage report -->
                <div class="bg-white rounded-3xl border border-slate-200 shadow-xl shadow-slate-200/60 p-5 sm:p-7">
                    <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                        <span class="font-bold text-lg">আজকের প্রিন্ট</span>
                        <span class="text-sm text-slate-500">নমুনা</span>
                    </div>
                    @foreach([['রফিক (হিসাব)', 'Salary Sheet.pdf', '১২'], ['সুমাইয়া (HR)', 'Offer Letter.docx', '৪'], ['তানভীর (সেলস)', 'Quotation.pdf', '৩০'], ['নাসরিন (এডমিন)', 'Notice.pdf', '৮']] as [$name, $file, $pages])
                        <div class="flex items-center justify-between gap-4 py-3.5 border-b border-slate-100 last:border-0">
                            <div class="min-w-0">
                                <div class="font-bold text-base">{{ $name }}</div>
                                <div class="text-sm text-slate-500 truncate">{{ $file }}</div>
                            </div>
                            <div class="text-xl font-bold text-indigo-600 shrink-0">{{ $pages }} <span class="text-sm font-medium text-slate-500">পাতা</span></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="bg-white border-y border-slate-200 px-4 sm:px-6 lg:px-8 py-14">
            <div class="max-w-6xl mx-auto">
                <h2 class="text-3xl font-bold mb-8">অফিসে কী সুবিধা হবে</h2>
                <div class="grid sm:grid-cols-2 gap-x-10 gap-y-8">
                    @foreach($benefits as [$title, $text])
                        <div class="border-l-4 border-indigo-500 pl-5">
                            <h3 class="text-lg font-bold">{{ $title }}</h3>
                            <p class="text-base text-slate-600 mt-1 leading-relaxed">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="px-4 sm:px-6 lg:px-8 py-14">
            <div class="max-w-6xl mx-auto">
                <h2 class="text-3xl font-bold mb-8">৩ ধাপে চালু</h2>
                <ol class="grid md:grid-cols-3 gap-8">
                    @foreach($steps as $i => [$title, $text])
                        <li>
                            <span class="w-11 h-11 rounded-full bg-indigo-600 text-white font-bold text-lg flex items-center justify-center">{{ ['১', '২', '৩'][$i] }}</span>
                            <h3 class="text-lg font-bold mt-4">{{ $title }}</h3>
                            <p class="text-base text-slate-600 mt-1 leading-relaxed">{{ $text }}</p>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>

        <section id="office-pricing" class="bg-white border-y border-slate-200 px-4 sm:px-6 lg:px-8 py-14 scroll-mt-20">
            <div class="max-w-6xl mx-auto">
                <h2 class="text-3xl font-bold">অফিসের প্যাকেজ</h2>
                <p class="text-base text-slate-600 mt-2 mb-8">আগে ৭ দিন ফ্রি চালিয়ে দেখুন, পছন্দ হলে প্যাকেজ নিন।</p>
                <div class="grid md:grid-cols-3 gap-6">
                    @foreach($plans as [$name, $price, $per, $items, $plan, $featured])
                        <div class="rounded-3xl p-7 flex flex-col {{ $featured ? 'border-2 border-indigo-600 bg-indigo-50/40' : 'border border-slate-200' }}">
                            <h3 class="text-lg font-bold">{{ $name }}</h3>
                            <div class="my-4"><span class="text-4xl font-bold text-indigo-600">{{ $price }}</span> <span class="text-base text-slate-500">{{ $per }}</span></div>
                            <ul class="space-y-2 text-base text-slate-700 mb-7">
                                @foreach($items as $item)
                                    <li class="flex gap-2"><span class="text-indigo-600 font-bold">✓</span> {{ $item }}</li>
                                @endforeach
                            </ul>
                            <a href="{{ $planUrl($plan) }}" class="mt-auto py-3.5 rounded-2xl font-bold text-base text-center transition-colors {{ $featured ? 'bg-indigo-600 hover:bg-indigo-700 text-white' : 'bg-slate-100 hover:bg-slate-200 text-slate-900' }}">{{ auth()->check() ? 'প্যাকেজ নিন' : 'ফ্রি ট্রায়াল শুরু করুন' }}</a>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="px-4 sm:px-6 lg:px-8 py-14">
            <div class="max-w-3xl mx-auto">
                <h2 class="text-3xl font-bold mb-6">সাধারণ প্রশ্ন</h2>
                @foreach($faqs as [$question, $answer])
                    <div class="py-5 border-b border-slate-200">
                        <h3 class="text-lg font-bold">{{ $question }}</h3>
                        <p class="text-base text-slate-600 mt-1 leading-relaxed">{{ $answer }}</p>
                    </div>
                @endforeach
                <p class="text-base text-slate-600 mt-8">আরও জানতে কল করুন: <a href="tel:01644416378" class="font-bold text-indigo-700 underline">01644416378</a></p>
            </div>
        </section>
    </main>

    @include('partials.footer')
</body>
</html>
