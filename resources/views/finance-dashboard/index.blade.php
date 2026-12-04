<x-app-layout :fullWidth="true">
    <x-slot name="header">
        <x-ui.page-header title="Domknięcie miesiąca" />
    </x-slot>

    @include('finance-dashboard._switch', ['active' => 'dashboard'])

    <livewire:finance-dashboard />

    <script>
        window.clFinanceStage = function (root) {
            if (!(root instanceof Element)) return;
            const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            root.querySelectorAll('[data-fd-p]').forEach((el) => {
                const target = el.getAttribute('data-fd-p');
                if (still) {
                    el.style.setProperty('--fd-p', target);
                    return;
                }
                el.style.setProperty('--fd-p', '0');
                requestAnimationFrame(() => requestAnimationFrame(() => el.style.setProperty('--fd-p', target)));
            });

            root.querySelectorAll('[data-fd-count]').forEach((el) => {
                const target = Number(el.getAttribute('data-fd-count'));
                if (!Number.isFinite(target) || still) return;
                const delay = Number(el.getAttribute('data-fd-delay') || 0);
                const duration = 1300;
                el.textContent = '0';
                setTimeout(() => {
                    const startedAt = performance.now();
                    const tick = (now) => {
                        const t = Math.min(1, (now - startedAt) / duration);
                        const eased = 1 - Math.pow(1 - t, 3);
                        el.textContent = String(Math.round(target * eased));
                        if (t < 1) requestAnimationFrame(tick);
                    };
                    requestAnimationFrame(tick);
                }, delay);
            });
        };
    </script>
</x-app-layout>
