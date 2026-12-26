<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>লগইন – PrintSheba (প্রিন্ট সেবা)</title>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Hind Siliguri', sans-serif;
            background-color: #fafafa;
            background-image: radial-gradient(#d1d5db 1.2px, transparent 1.2px);
            background-size: 24px 24px;
        }
        @keyframes floatIcon {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-7px) rotate(-3deg); }
        }
        @keyframes laserScan {
            0% { top: 15%; opacity: 0.2; }
            50% { top: 80%; opacity: 1; }
            100% { top: 15%; opacity: 0.2; }
        }
        .anim-float { animation: floatIcon 3.6s ease-in-out infinite; }
        .anim-laser {
            position: absolute;
            left: 15%;
            width: 70%;
            height: 2px;
            background: linear-gradient(90deg, transparent, #f43f5e, #ef4444, transparent);
            box-shadow: 0 0 10px 2px rgba(244, 63, 94, 0.8);
            animation: laserScan 2s ease-in-out infinite;
        }
    </style>
    <link rel="icon" type="image/svg+xml" href="{{ asset('logo.svg') }}">
</head>
<body class="min-h-screen flex flex-col justify-center items-center p-4">
    <div class="w-full max-w-md">
        <!-- Brand Header with Animated Illustration -->
        <div class="text-center mb-6">
            <a href="/" class="inline-flex items-center gap-3 group">
                <img src="{{ asset('logo.svg') }}" alt="PrintSheba Logo" class="w-12 h-12 rounded-2xl shadow-lg group-hover:scale-105 transition-transform duration-300">
                <div class="text-left">
                    <div class="text-2xl font-black text-slate-900 font-en tracking-tight">Print<span class="text-rose-500">Sheba</span></div>
                    <span class="text-[10px] tracking-widest text-slate-400 font-bold block uppercase -mt-1">অফিস ও দোকানের প্রিন্ট</span>
                </div>
            </a>
            <h1 class="text-2xl font-black text-slate-900 mt-5">লগইন</h1>
            <p class="text-sm text-slate-500 mt-1">আপনার ড্যাশবোর্ডে প্রবেশ করতে ইমেইল ও পাসওয়ার্ড দিন</p>
        </div>

        <!-- Login Card -->
        <div class="bg-white rounded-3xl p-8 border border-slate-200 shadow-xl shadow-slate-200/50">
            @if(session('info'))
                <div class="mb-5 p-3 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 text-xs font-semibold">
                    {{ session('info') }}
                </div>
            @endif

            @if($errors->any())
                <div class="mb-5 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
                    {{ $errors->first() }}
                </div>
            @endif

            <form action="{{ route('login') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="email" class="block text-xs font-bold text-slate-700 mb-1.5">ইমেইল ঠিকানা</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                        class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm focus:outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-500/20 transition-all"
                        placeholder="yourname@gmail.com">
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="password" class="block text-xs font-bold text-slate-700">পাসওয়ার্ড</label>
                        <a href="{{ route('password.request') }}" class="text-xs font-bold text-rose-600 hover:underline">
                            পাসওয়ার্ড ভুলে গেছেন?
                        </a>
                    </div>
                    <div class="relative">
                    <input type="password" id="password" name="password" required autocomplete="current-password"
                        class="w-full pl-4 pr-16 py-3 rounded-xl border border-slate-200 text-sm focus:outline-none focus:border-rose-500 focus:ring-2 focus:ring-rose-500/20 transition-all"
                        placeholder="আপনার গোপন পাসওয়ার্ড দিন">
                        <button type="button" id="togglePassword" aria-controls="password" aria-pressed="false" class="absolute inset-y-0 right-0 px-4 text-xs font-bold text-slate-600 hover:text-rose-600">দেখুন</button>
                    </div>
                </div>

                <div class="flex items-center justify-between text-xs pt-1">
                    <label for="remember" class="flex items-center gap-2 cursor-pointer text-slate-600 min-h-[44px]">
                        <input type="checkbox" id="remember" name="remember" class="rounded accent-rose-500 w-4 h-4">
                        <span>মনে রাখুন (Remember Me)</span>
                    </label>
                </div>

                <button type="submit" class="w-full min-h-[48px] py-3.5 px-6 rounded-xl bg-rose-500 hover:bg-rose-600 text-white font-bold text-sm shadow-lg shadow-rose-500/25 transition-all hover:scale-[1.01] flex items-center justify-center">
                    লগইন করুন →
                </button>
            </form>

            <div class="mt-6 pt-6 border-t border-slate-100 text-center text-sm text-slate-600">
                অ্যাকাউন্ট নেই? নতুন খুলুন:
                <div class="grid grid-cols-2 gap-3 mt-3">
                    <a href="{{ route('register', ['type' => 'office']) }}" class="py-3 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 font-bold transition-colors">অফিস</a>
                    <a href="{{ route('register', ['type' => 'shop']) }}" class="py-3 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold transition-colors">দোকান</a>
                </div>
            </div>
        </div>
    </div>
    <script>
        document.getElementById('togglePassword').addEventListener('click', function () {
            const input = document.getElementById('password');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            this.textContent = show ? 'লুকান' : 'দেখুন';
            this.setAttribute('aria-pressed', show);
        });
    </script>
</body>
</html>
