<nav class="fd-switch mb-3" aria-label="Widoki finansowe">
    <a href="{{ route('finance-dashboard.index', request()->only('period')) }}" @class(['fd-switch__item', 'is-active' => $active === 'dashboard'])>
        <i class="bi bi-speedometer2"></i> Domknięcie miesiąca
    </a>
    <a href="{{ route('finance-dashboard.matching', request()->only('period')) }}" @class(['fd-switch__item', 'is-active' => $active === 'matching'])>
        <i class="bi bi-stars"></i> Studio dopasowań
    </a>
    <a href="{{ route('finance-dashboard.pnl', request()->only('period', 'company')) }}" @class(['fd-switch__item', 'is-active' => $active === 'pnl'])>
        <i class="bi bi-graph-up-arrow"></i> Finanse
    </a>
</nav>
<style>
    .fd-switch { display: inline-flex; gap: 0.25rem; padding: 0.25rem; border-radius: 14px; border: 1px solid var(--glass-border); background: rgba(13, 18, 30, 0.45); }
    .fd-switch__item { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.45rem 0.9rem; border-radius: 10px; font-size: 0.86rem; font-weight: 600; color: #cbd5e1; text-decoration: none; transition: background 0.2s ease, color 0.2s ease; }
    .fd-switch__item:hover { color: #fff; background: rgba(148, 163, 184, 0.1); }
    .fd-switch__item.is-active { color: #fff; background: rgba(99, 102, 241, 0.22); box-shadow: inset 0 0 0 1px rgba(129, 140, 248, 0.4); }
</style>
