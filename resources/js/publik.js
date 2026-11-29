import Lenis from 'lenis';
import 'lenis/dist/lenis.css';

/*
 * Smooth "floating" mouse-wheel scrolling for the public pages, in the spirit of getartcraft.com.
 * Each frame the page moves 12% of the remaining distance (lerp), giving an exponential ease-out.
 * Touch scrolling stays native, and nothing happens for visitors who prefer reduced motion.
 */
if (! window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const lenis = new Lenis({ lerp: 0.12 });
    window.lenis = lenis;

    const raf = (time) => {
        lenis.raf(time);
        requestAnimationFrame(raf);
    };
    requestAnimationFrame(raf);

    // In-page anchor links glide to their section (Lenis honours each section's scroll-margin-top).
    document.addEventListener('click', (event) => {
        const tautan = event.target.closest('a[href*="#"]');
        if (! tautan || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) return;

        const url = new URL(tautan.href, window.location.href);
        if (url.origin !== window.location.origin || url.pathname !== window.location.pathname || url.hash.length < 2) return;

        const sasaran = document.getElementById(decodeURIComponent(url.hash.slice(1)));
        if (! sasaran) return;

        event.preventDefault();
        tautan.closest('details[open]')?.removeAttribute('open');
        history.pushState(null, '', url.hash);
        lenis.scrollTo(sasaran, { duration: 1.2 });
    });
}
