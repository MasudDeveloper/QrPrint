{{-- Keeps the staff member's name on this device only; nothing extra is sent to the server. --}}
<div id="rememberedName" class="hidden items-center justify-between gap-2 rounded-xl bg-indigo-50 border border-indigo-100 px-3 py-2 text-xs text-indigo-900">
    <span>এই ডিভাইসে মনে রাখা নাম বসানো হয়েছে।</span>
    <button type="button" id="forgetName" class="shrink-0 font-bold underline">আমি অন্য কেউ</button>
</div>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const key = @json('ps_employee_' . $shop->id);
        const input = document.querySelector('input[name="employee_name"]');
        const note = document.getElementById('rememberedName');
        const show = (on) => { note.classList.toggle('hidden', !on); note.classList.toggle('flex', on); };
        // Private browsing may refuse storage: the form must keep working without it.
        const store = (action) => { try { return action(window.localStorage); } catch (e) { return null; } };

        const saved = store((s) => s.getItem(key));
        if (saved && !input.value) {
            input.value = saved;
            show(true);
        }
        document.getElementById('forgetName').addEventListener('click', () => {
            store((s) => s.removeItem(key));
            input.value = '';
            show(false);
            input.focus();
        });
        input.addEventListener('input', () => show(false));
        input.form.addEventListener('submit', () => {
            const name = input.value.trim();
            if (name) store((s) => s.setItem(key, name));
        });
    });
</script>
