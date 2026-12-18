@props([
    'title' => 'Wskazówka',
    'direction' => 'top', // top, bottom
])

@php
    $isBottom = $direction === 'bottom';
@endphp

@once
<style>
    .tooltip-hotspot {
        position: relative;
        display: inline-flex;
        align-items: center;
        cursor: help;
    }

    .tooltip-box {
        --tooltip-nudge: 0px;
        position: absolute;
        left: 50%;
        transform: translateX(calc(-50% + var(--tooltip-nudge)));
        width: min(280px, calc(100vw - 24px));
        max-width: calc(100vw - 24px);
        min-width: 0;
        box-sizing: border-box;
        background: rgba(20, 20, 20, 0.95);
        border-radius: 14px;
        padding: 14px 16px;
        box-shadow: 0 16px 45px rgba(0, 0, 0, .5);
        font-size: 13px;
        line-height: 1.45;
        opacity: 0;
        pointer-events: none;
        transition: opacity .15s ease, transform .15s ease;
        z-index: 9999;
    }

    .tooltip-box.tooltip-top {
        bottom: 140%;
    }

    .tooltip-box.tooltip-bottom {
        top: 140%;
    }

    .tooltip-hotspot.active .tooltip-box.tooltip-top {
        opacity: 1;
        pointer-events: auto;
        transform: translateX(calc(-50% + var(--tooltip-nudge))) translateY(-4px);
    }

    .tooltip-box.is-open {
        opacity: 1;
        pointer-events: auto;
    }

    .tooltip-hotspot.active .tooltip-box.tooltip-bottom {
        opacity: 1;
        pointer-events: auto;
        transform: translateX(calc(-50% + var(--tooltip-nudge))) translateY(4px);
    }

    .tooltip-title {
        font-weight: 600;
        margin-bottom: 4px;
        color: #ffffff;
        white-space: normal;
        overflow-wrap: anywhere;
    }

    .tooltip-text {
        color: #ffffff;
    }
</style>
<script>
    (function () {
        if (window.__clTooltipBound) return;
        window.__clTooltipBound = true;

        function placeTooltip(host) {
            var box = host.querySelector('.tooltip-box') || host._clTooltipBox;
            if (!box) return;
            if (box.parentElement !== document.body) {
                document.body.appendChild(box);
                host._clTooltipBox = box;
            }
            var margin = 12;
            var viewW = Math.min(window.innerWidth, document.documentElement.clientWidth || window.innerWidth);
            var viewH = window.innerHeight;
            var hostRect = host.getBoundingClientRect();
            var width = Math.min(280, viewW - margin * 2);
            box.style.setProperty('position', 'fixed', 'important');
            box.style.setProperty('transform', 'none', 'important');
            box.style.setProperty('transition', 'none', 'important');
            box.style.setProperty('bottom', 'auto', 'important');
            box.style.setProperty('right', 'auto', 'important');
            box.style.setProperty('width', width + 'px', 'important');
            box.style.setProperty('max-width', width + 'px', 'important');
            box.classList.add('is-open');
            var boxHeight = box.offsetHeight || 72;
            var left = hostRect.left + (hostRect.width / 2) - (width / 2);
            left = Math.max(margin, Math.min(left, viewW - margin - width));
            var top = hostRect.top - boxHeight - 10;
            if (top < margin) {
                top = hostRect.bottom + 10;
            }
            if (top + boxHeight > viewH - margin) {
                top = Math.max(margin, viewH - margin - boxHeight);
            }
            box.style.setProperty('left', left + 'px', 'important');
            box.style.setProperty('top', top + 'px', 'important');
        }

        document.addEventListener('click', function (e) {
            var host = e.target.closest('[data-cl-tooltip]');
            document.querySelectorAll('[data-cl-tooltip].active').forEach(function (el) {
                if (el !== host) {
                    el.classList.remove('active');
                    if (el._clTooltipBox) el._clTooltipBox.classList.remove('is-open');
                }
            });
            if (!host) {
                document.querySelectorAll('.tooltip-box.is-open').forEach(function (box) {
                    box.classList.remove('is-open');
                });
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            host.classList.toggle('active');
            if (host.classList.contains('active')) {
                placeTooltip(host);
            } else if (host._clTooltipBox) {
                host._clTooltipBox.classList.remove('is-open');
            }
        }, true);

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            document.querySelectorAll('[data-cl-tooltip].active').forEach(function (el) {
                el.classList.remove('active');
                if (el._clTooltipBox) el._clTooltipBox.classList.remove('is-open');
            });
        });

        window.addEventListener('resize', function () {
            document.querySelectorAll('[data-cl-tooltip].active').forEach(placeTooltip);
        });
    })();
</script>
@endonce

<span class="tooltip-hotspot" data-cl-tooltip>
    {{ $slot }}

    <span class="tooltip-box {{ $isBottom ? 'tooltip-bottom' : 'tooltip-top' }}">
        <span style="display: flex; gap: 10px; align-items: flex-start;">
            <i class="bi bi-lightbulb-fill" style="font-size: 18px; color: #facc15;"></i>
            <span>
                <span class="tooltip-title">{{ $title }}</span>
            </span>
        </span>
    </span>
</span>
