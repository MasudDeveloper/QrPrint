<x-mail::message>
# মেয়াদ শেষ হতে {{ $shop->time_remaining_label }}

প্রিয় {{ $shop->user->name }},

**{{ $shop->name }}**-এর PrintSheba প্যাকেজের মেয়াদ শেষ হবে **{{ $shop->formatted_expires_at }}, {{ $shop->subscription_expires_at->format('h:i A') }}**।

এর মধ্যে নবায়ন না করলে {{ $shop->is_office_mode ? 'কর্মীরা' : 'কাস্টমাররা' }} আর প্রিন্ট পাঠাতে পারবেন না। নবায়ন করলেই আবার চালু হবে।

<x-mail::button :url="route('shop.subscription')">
প্যাকেজ নবায়ন করুন
</x-mail::button>

ইতিমধ্যে টাকা পাঠিয়ে থাকলে এই ইমেইল উপেক্ষা করুন।

ধন্যবাদ,<br>
PrintSheba
</x-mail::message>
