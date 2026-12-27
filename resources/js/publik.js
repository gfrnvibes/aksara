import Lenis from 'lenis';
import 'lenis/dist/lenis.css';
import { animate, stagger } from 'animejs';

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

    // Looping animasi heading hero dengan Anime.js (pergantian kata per kata yang halus).
    const heroHeading = document.querySelector('[data-hero-loop]');
    if (heroHeading) {
        const daftarKalimat = JSON.parse(heroHeading.dataset.heroLoop || '[]');
        const elAtas = heroHeading.querySelector('[data-hero-atas]');
        const elBawah = heroHeading.querySelector('[data-hero-bawah]');

        const pecahKata = (teks, kelasTambahan = '') =>
            String(teks)
                .trim()
                .split(/\s+/)
                .map((kata) => {
                    const span = document.createElement('span');
                    span.className = `inline-block will-change-transform ${kelasTambahan}`.trim();
                    span.dataset.heroKata = '';
                    span.textContent = kata;

                    return span;
                });

        const isiBaris = (wadah, teks, sorot = '') => {
            wadah.replaceChildren();
            const kataBiasa = pecahKata(teks);
            kataBiasa.forEach((span, i) => {
                wadah.appendChild(span);
                if (i < kataBiasa.length - 1 || sorot) {
                    wadah.appendChild(document.createTextNode(' '));
                }
            });

            if (sorot) {
                const kataSorot = pecahKata(sorot, 'font-medium whitespace-nowrap text-hutan');
                kataSorot.forEach((span, i) => {
                    wadah.appendChild(span);
                    if (i < kataSorot.length - 1) {
                        wadah.appendChild(document.createTextNode(' '));
                    }
                });
            }
        };

        if (daftarKalimat.length > 1 && elAtas && elBawah) {
            let indeks = 0;
            let timer = null;

            const jadwalkan = (jeda = 3200) => {
                clearTimeout(timer);
                timer = setTimeout(putarBerikutnya, jeda);
            };

            const putarBerikutnya = () => {
                if (document.hidden) {
                    jadwalkan(1000);
                    return;
                }

                // Pastikan teks awal sudah dipecah per kata sebelum animasi keluar pertama kali.
                if (! heroHeading.querySelector('[data-hero-kata]')) {
                    const awal = daftarKalimat[0];
                    elAtas.style.animation = 'none';
                    elBawah.style.animation = 'none';
                    isiBaris(elAtas, awal.atas);
                    isiBaris(elBawah, awal.bawah, awal.sorot);
                }

                const kataKeluar = heroHeading.querySelectorAll('[data-hero-kata]');

                animate(kataKeluar, {
                    translateY: ['0%', '-115%'],
                    opacity: [1, 0],
                    filter: ['blur(0px)', 'blur(6px)'],
                    delay: stagger(28),
                    duration: 420,
                    ease: 'inExpo',
                    onComplete: () => {
                        indeks = (indeks + 1) % daftarKalimat.length;
                        const berikut = daftarKalimat[indeks];

                        isiBaris(elAtas, berikut.atas);
                        isiBaris(elBawah, berikut.bawah, berikut.sorot);

                        const kataMasuk = heroHeading.querySelectorAll('[data-hero-kata]');
                        animate(kataMasuk, {
                            translateY: ['115%', '0%'],
                            opacity: [0, 1],
                            filter: ['blur(6px)', 'blur(0px)'],
                            delay: stagger(45),
                            duration: 750,
                            ease: 'outExpo',
                            onComplete: () => jadwalkan(3200),
                        });
                    },
                });
            };

            jadwalkan(3200);
        }
    }
}
