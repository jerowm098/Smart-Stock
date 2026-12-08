import { useEffect, useRef, useState } from 'react';

const PULL_THRESHOLD = 62;
const MAX_PULL = 90;
const DEADZONE = 8;

function hasScrolledAncestor(target) {
    let el = target instanceof Element ? target : null;
    while (el && el !== document.body && el !== document.documentElement) {
        const style = window.getComputedStyle(el);
        const overflowY = style.overflowY;
        const scrollable =
            (overflowY === 'auto' || overflowY === 'scroll' || overflowY === 'overlay') &&
            el.scrollHeight > el.clientHeight + 2;
        if (scrollable && el.scrollTop > 2) {
            return true;
        }
        el = el.parentElement;
    }

    const docTop = window.scrollY || document.documentElement.scrollTop || document.body.scrollTop || 0;
    if (docTop > 2) return true;

    const mainScroll = document.querySelector('.content-scroll, .landing-scroll');
    if (mainScroll && mainScroll.scrollTop > 2) return true;

    return false;
}

function isBlockedTarget(target) {
    if (!(target instanceof Element)) return true;
    return Boolean(
        target.closest(
            '.modal-overlay, .modal, .sidebar.is-open, .notif-panel, .user-menu-panel, .activity-options-panel, input, textarea, select, [data-no-ptr="true"]'
        )
    );
}

/**
 * Clean single-icon mobile Pull-to-Refresh indicator.
 */
export default function PullToRefresh() {
    const [pull, setPull] = useState(0);
    const [refreshing, setRefreshing] = useState(false);

    const stateRef = useRef({
        armed: false,
        pulling: false,
        refreshing: false,
        startX: 0,
        startY: 0,
        pull: 0,
    });

    useEffect(() => {
        const onTouchStart = (e) => {
            const st = stateRef.current;
            if (st.refreshing || e.touches.length !== 1) return;
            if (isBlockedTarget(e.target) || hasScrolledAncestor(e.target)) {
                st.armed = false;
                return;
            }
            const t = e.touches[0];
            st.armed = true;
            st.pulling = false;
            st.startX = t.clientX;
            st.startY = t.clientY;
            st.pull = 0;
        };

        const onTouchMove = (e) => {
            const st = stateRef.current;
            if (!st.armed || st.refreshing || e.touches.length !== 1) return;

            const t = e.touches[0];
            const dx = t.clientX - st.startX;
            const dy = t.clientY - st.startY;

            if (!st.pulling) {
                if (dy < 0 || Math.abs(dx) > Math.abs(dy) * 1.1) {
                    st.armed = false;
                    return;
                }
                if (dy < DEADZONE) return;
                if (hasScrolledAncestor(e.target)) {
                    st.armed = false;
                    return;
                }
                st.pulling = true;
            }

            if (dy <= DEADZONE) {
                st.pull = 0;
                setPull(0);
                return;
            }

            if (e.cancelable) {
                e.preventDefault();
            }

            const damped = Math.min(MAX_PULL, (dy - DEADZONE) * 0.5);
            st.pull = damped;
            setPull(damped);
        };

        const finishTouch = () => {
            const st = stateRef.current;
            if (!st.armed && !st.pulling) return;

            const shouldRefresh = st.pulling && st.pull >= PULL_THRESHOLD && !st.refreshing;
            st.armed = false;
            st.pulling = false;

            if (shouldRefresh) {
                st.refreshing = true;
                st.pull = 56;
                setRefreshing(true);
                setPull(56);
                window.setTimeout(() => {
                    window.location.reload();
                }, 400);
            } else {
                st.pull = 0;
                setPull(0);
            }
        };

        window.addEventListener('touchstart', onTouchStart, { passive: true });
        window.addEventListener('touchmove', onTouchMove, { passive: false });
        window.addEventListener('touchend', finishTouch, { passive: true });
        window.addEventListener('touchcancel', finishTouch, { passive: true });

        return () => {
            window.removeEventListener('touchstart', onTouchStart);
            window.removeEventListener('touchmove', onTouchMove);
            window.removeEventListener('touchend', finishTouch);
            window.removeEventListener('touchcancel', finishTouch);
        };
    }, []);

    const progress = Math.min(1, pull / PULL_THRESHOLD);
    const isVisible = pull > 2 || refreshing;

    return (
        <div
            className={`ptr-indicator${isVisible ? ' is-visible' : ''}${refreshing ? ' is-refreshing' : ''}`}
            style={{
                transform: `translate3d(-50%, ${isVisible ? Math.round(pull - 16) : -52}px, 0) scale(${isVisible ? (0.75 + 0.25 * progress).toFixed(3) : 0.6})`,
                opacity: isVisible ? Math.min(1, 0.25 + progress * 0.85) : 0,
            }}
            aria-hidden={!refreshing}
            role={refreshing ? 'status' : undefined}
            aria-label={refreshing ? 'Refreshing page' : undefined}
        >
            <svg
                className="ptr-spinner-svg"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.4"
                strokeLinecap="round"
                strokeLinejoin="round"
                style={refreshing ? undefined : { transform: `rotate(${Math.round(progress * 300)}deg)` }}
            >
                <path d="M21 12a9 9 0 1 1-2.64-6.36" />
                <polyline points="21 3 21 9 15 9" />
            </svg>
        </div>
    );
}
