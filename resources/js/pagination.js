const statusRegion = new WeakMap();

export const WAKTU_SKELETON_MIN = 380;

const dapatkanRegion = (elemen) => {
    const target = elemen?.closest('[data-pagination-target]')?.dataset.paginationTarget;

    if (target) {
        return Array.from(document.querySelectorAll('[data-pagination-region]'))
            .find((region) => region.dataset.paginationRegion === target) ?? null;
    }

    return elemen?.closest('[data-pagination-region]') ?? null;
};

const dapatkanRegionTarget = (elemen) => {
    const target = elemen?.closest('[data-pagination-target]')?.dataset.paginationTarget;

    if (target) {
        const nama = target.split(',').map((item) => item.trim()).filter(Boolean);
        const regions = Array.from(document.querySelectorAll('[data-pagination-region]'))
            .filter((region) => nama.includes(region.dataset.paginationRegion));
        return regions.length > 0 ? regions : (dapatkanRegion(elemen) ? [dapatkanRegion(elemen)] : []);
    }

    const region = elemen?.closest('[data-pagination-region]');
    return region ? [region] : [];
};

const adalahParameterHalaman = (kunci) => kunci === 'page' || kunci.endsWith('_page');

const bersihkanParameterHalaman = (url) => {
    Array.from(url.searchParams.keys()).forEach((kunci) => {
        if (adalahParameterHalaman(kunci)) url.searchParams.delete(kunci);
    });
    return url;
};

const samaAlamat = (a, b) => a.replace(/\/+$/, '') === b.replace(/\/+$/, '');

const penyaringTeks = {
    acceptNode(simpul) {
        if (!simpul.nodeValue.trim()) return NodeFilter.FILTER_REJECT;
        if (simpul.parentElement?.closest('script, style, thead, caption, [data-pagination-header], [data-pagination-filter], [data-table-footer], [data-pagination-skeleton-keep]')) {
            return NodeFilter.FILTER_REJECT;
        }
        return NodeFilter.FILTER_ACCEPT;
    },
};

const ukuranTeks = (akar) => {
    const hasil = [];
    const walker = document.createTreeWalker(akar, NodeFilter.SHOW_TEXT, penyaringTeks);

    while (walker.nextNode()) {
        const rentang = document.createRange();
        rentang.selectNodeContents(walker.currentNode);
        const kotak = rentang.getBoundingClientRect();
        hasil.push({ lebar: kotak.width, tinggi: kotak.height });
    }

    return hasil;
};

const pasangBatangSkeleton = (akar, ukuran) => {
    const walker = document.createTreeWalker(akar, NodeFilter.SHOW_TEXT, penyaringTeks);
    const daftar = [];

    while (walker.nextNode()) daftar.push(walker.currentNode);

    daftar.forEach((simpul, indeks) => {
        const metrik = ukuran[indeks] ?? { lebar: 0, tinggi: 0 };

        if (!metrik.lebar || !metrik.tinggi) {
            simpul.nodeValue = '';
            return;
        }

        const batang = document.createElement('span');
        batang.className = 'saskansa-skeleton-text';
        batang.style.width = `${Math.max(10, metrik.lebar)}px`;
        batang.style.height = `${Math.max(8, metrik.tinggi)}px`;
        simpul.replaceWith(batang);
    });
};

export const buatSkeleton = (region, target = null) => {
    const ukuran = ukuranTeks(region);
    const isi = region.cloneNode(true);
    const badanKartu = isi.querySelector('[data-pagination-skeleton-cards]');
    const totalKartu = Number(region.dataset.paginationPendingTotal || region.dataset.paginationTotal);
    const kartuPerHalaman = Number(region.dataset.paginationPerPage);

    if (badanKartu && totalKartu > 0 && kartuPerHalaman > 0) {
        const halamanTujuan = target
            ? Math.max(1, Number(new URL(target, window.location.href).searchParams.get('page')) || 1)
            : Math.max(1, Number(new URL(region.dataset.paginationUrl || window.location.href).searchParams.get('page')) || 1);
        const jumlahKartu = Math.max(0, Math.min(kartuPerHalaman, totalKartu - ((halamanTujuan - 1) * kartuPerHalaman)));
        Array.from(badanKartu.querySelectorAll('.slip-card')).slice(jumlahKartu).forEach((kartu) => kartu.remove());
    }
    const atributDihapus = [
        'id',
        'aria-busy',
        'data-pagination-region',
        'data-pagination-body',
        'data-table-body',
        'data-card-body',
        'data-body',
        'data-hbody',
    ];

    atributDihapus.forEach((atribut) => isi.removeAttribute(atribut));
    isi.removeAttribute('data-reveal');
    isi.querySelectorAll(`[${atributDihapus.join('], [')}], [data-reveal]`).forEach((elemen) => {
        atributDihapus.forEach((atribut) => elemen.removeAttribute(atribut));
        elemen.removeAttribute('data-reveal');
    });
    isi.querySelectorAll('a, button, input, select, textarea').forEach((elemen) => {
        elemen.setAttribute('tabindex', '-1');
        elemen.setAttribute('aria-hidden', 'true');
    });
    pasangBatangSkeleton(isi, ukuran);

    const pembungkus = document.createElement(region.tagName === 'TBODY' ? 'tbody' : 'div');
    pembungkus.className = region.tagName === 'TBODY'
        ? `${region.className} saskansa-pagination-skeleton`.trim()
        : 'saskansa-pagination-skeleton';
    pembungkus.setAttribute('aria-hidden', 'true');
    pembungkus.inert = true;

    if (region.tagName === 'TBODY') {
        while (isi.firstChild) pembungkus.appendChild(isi.firstChild);
    } else {
        pembungkus.appendChild(isi);
    }

    return pembungkus;
};

const tungguSkeletonKeluar = (skeleton) => new Promise((selesai) => {
    skeleton.classList.add('saskansa-pagination-skeleton-keluar');
    window.setTimeout(selesai, 140);
});

export const tampilkanDataBaru = (region) => {
    region.classList.add('saskansa-pagination-masuk');
    window.setTimeout(() => region.classList.remove('saskansa-pagination-masuk'), 220);
};

const penanganHalaman = new WeakMap();
const statusHalaman = new WeakMap();

const bacaVariabelJson = (dokumen, nama) => {
    const pola = new RegExp(`(?:const|let|var)\\s+${nama}\\s*=\\s*`);

    for (const skrip of dokumen.querySelectorAll('script')) {
        const teks = skrip.textContent || '';
        const cocok = pola.exec(teks);
        if (!cocok) continue;

        let indeks = cocok.index + cocok[0].length;
        while (/\s/.test(teks[indeks] ?? '')) indeks += 1;

        const awal = teks[indeks];
        if (awal !== '{' && awal !== '[') continue;

        let kedalaman = 0;
        let dalamString = false;
        let tandaKutip = '';
        let terescaping = false;

        for (let i = indeks; i < teks.length; i += 1) {
            const karakter = teks[i];

            if (dalamString) {
                if (terescaping) {
                    terescaping = false;
                } else if (karakter === '\\') {
                    terescaping = true;
                } else if (karakter === tandaKutip) {
                    dalamString = false;
                }
                continue;
            }

            if (karakter === '"' || karakter === "'") {
                dalamString = true;
                tandaKutip = karakter;
                continue;
            }

            if (karakter === '{' || karakter === '[') kedalaman += 1;

            if (karakter === '}' || karakter === ']') {
                kedalaman -= 1;
                if (kedalaman === 0) {
                    try {
                        return JSON.parse(teks.slice(indeks, i + 1));
                    } catch {
                        return null;
                    }
                }
            }
        }
    }

    return null;
};

const badanHalamanAsync = (root) => {
    const pemilih = '[data-pagination-body], [data-table-body], [data-card-body], [data-body], [data-hbody]';
    const calon = Array.from(root.querySelectorAll(pemilih))
        .filter((badan) => !badan.closest('[data-pagination-skeleton-keep]'));

    return calon.filter((badan) => !calon.some((lain) => lain !== badan && lain.contains(badan)));
};

export const daftarkanHalamanAsync = (root, variabel, terapkan) => {
    if (!root) return;

    root.setAttribute('data-pagination-async', '');
    if (!root.dataset.paginationUrl) root.dataset.paginationUrl = window.location.href;
    penanganHalaman.set(root, { variabel, terapkan });
};

export const navigasiHalamanAsync = async ({ url, root, paksa = false }) => {
    const penangan = penanganHalaman.get(root);
    if (!penangan) return false;

    const sebelumnya = statusHalaman.get(root);
    if (sebelumnya?.sedangMuat) {
        if (!paksa) return true;
        sebelumnya.pengendali?.abort();
    }

    const target = new URL(url, window.location.href);
    const pengendali = new AbortController();
    const mulai = performance.now();
    const badan = badanHalamanAsync(root);
    const skeleton = badan.map((elemen) => ({
        elemen,
        bayangan: buatSkeleton(elemen),
        tampilan: elemen.style.display,
    }));

    statusHalaman.set(root, { sedangMuat: true, pengendali });
    root.setAttribute('aria-busy', 'true');

    skeleton.forEach(({ elemen, bayangan, tampilan }) => {
        elemen.dataset.saskansaSkeletonDisplay = tampilan;
        elemen.style.display = 'none';
        elemen.setAttribute('aria-busy', 'true');
        elemen.insertAdjacentElement('beforebegin', bayangan);
    });

    try {
        const tanggapan = await fetch(target, {
            credentials: 'same-origin',
            headers: {
                Accept: 'text/html,application/xhtml+xml',
                'X-Requested-With': 'XMLHttpRequest',
                'X-Saskansa-Pagination': '1',
            },
            signal: pengendali.signal,
        });

        if (!tanggapan.ok) throw new Error(`HTTP ${tanggapan.status}`);

        if (tanggapan.redirected && /\/login(?:\/|$|\?)/.test(new URL(tanggapan.url).pathname)) {
            window.location.assign(tanggapan.url);
            return true;
        }

        const dokumen = new DOMParser().parseFromString(await tanggapan.text(), 'text/html');
        const muatan = {};

        Object.entries(penangan.variabel).forEach(([kunci, nama]) => {
            const nilai = bacaVariabelJson(dokumen, nama);
            if (nilai === null) throw new Error(`Variabel ${nama} tidak ditemukan pada respons.`);
            muatan[kunci] = nilai;
        });

        const sisaTampil = WAKTU_SKELETON_MIN - (performance.now() - mulai);
        if (sisaTampil > 0) {
            await new Promise((selesai) => window.setTimeout(selesai, sisaTampil));
        }

        await Promise.all(skeleton.map(({ bayangan }) => tungguSkeletonKeluar(bayangan)));
        penangan.terapkan(muatan);

        const rootBaru = root.id ? dokumen.getElementById(root.id) : dokumen.querySelector('[data-pagination-async]');
        if (rootBaru) {
            const footerLama = Array.from(root.querySelectorAll('[data-table-footer]')).filter((el) => !el.closest('.hidden'));
            const footerBaru = Array.from(rootBaru.querySelectorAll('[data-table-footer]')).filter((el) => !el.closest('.hidden'));
            footerLama.forEach((el, idx) => {
                if (footerBaru[idx]) el.innerHTML = footerBaru[idx].innerHTML;
            });
        }

        skeleton.forEach(({ elemen, bayangan, tampilan }) => {
            bayangan.remove();
            elemen.style.display = tampilan;
            delete elemen.dataset.saskansaSkeletonDisplay;
            elemen.removeAttribute('aria-busy');
            tampilkanDataBaru(elemen);
        });

        if (!samaAlamat(window.location.href, target.toString())) {
            window.history.pushState({ saskansaPagination: true }, '', target);
        }
        root.dataset.paginationUrl = target.toString();

        document.dispatchEvent(new CustomEvent('saskansa:pagination:updated', {
            detail: { root, url: target.toString() },
        }));
    } catch (error) {
        skeleton.forEach(({ elemen, bayangan, tampilan }) => {
            bayangan.remove();
            elemen.style.display = tampilan;
            delete elemen.dataset.saskansaSkeletonDisplay;
            elemen.removeAttribute('aria-busy');
        });

        if (error.name !== 'AbortError') {
            window.saskansaToast?.error('Gagal memuat halaman. Silakan coba lagi.', 'Terjadi Kesalahan');
        }
    } finally {
        if (statusHalaman.get(root)?.pengendali === pengendali) {
            statusHalaman.set(root, { sedangMuat: false, pengendali: null });
        }
        root.removeAttribute('aria-busy');
    }

    return true;
};

window.saskansaPagination = {
    ...window.saskansaPagination,
    daftarkanHalamanAsync,
    navigasiHalamanAsync,
};

const muatBanyakRegion = async (regions, target, { dorong = false, paksa = false } = {}) => {
    const sebelumnyaAktif = regions.some((region) => statusRegion.get(region)?.sedangMuat);
    if (sebelumnyaAktif) {
        if (!paksa) return;
        regions.forEach((region) => statusRegion.get(region)?.pengendali?.abort());
    }

    const url = new URL(target, window.location.href);
    const pengendali = new AbortController();
    const mulai = performance.now();
    const state = regions.map((region) => ({
        region,
        isiAwal: region.innerHTML,
        skeleton: buatSkeleton(region),
    }));

    state.forEach(({ region }) => {
        statusRegion.set(region, { sedangMuat: true, pengendali });
        region.setAttribute('aria-busy', 'true');
        region.classList.add('saskansa-pagination-sedang-muat');
    });
    state.forEach(({ region, skeleton }) => region.replaceChildren(skeleton));

    try {
        const tanggapan = await fetch(url, {
            credentials: 'same-origin',
            headers: {
                Accept: 'text/html,application/xhtml+xml',
                'X-Requested-With': 'XMLHttpRequest',
                'X-Saskansa-Pagination': '1',
            },
            signal: pengendali.signal,
        });

        if (!tanggapan.ok) throw new Error(`HTTP ${tanggapan.status}`);

        if (tanggapan.redirected && /\/login(?:\/|$|\?)/.test(new URL(tanggapan.url).pathname)) {
            state.forEach(({ region, isiAwal }) => { region.innerHTML = isiAwal; });
            window.location.assign(tanggapan.url);
            return;
        }

        const dokumen = new DOMParser().parseFromString(await tanggapan.text(), 'text/html');
        const pembaruan = state.map(({ region }) => {
            const id = region.dataset.paginationRegion;
            const regionBaru = Array.from(dokumen.querySelectorAll('[data-pagination-region]'))
                .find((calon) => calon.dataset.paginationRegion === id);
            if (!regionBaru) throw new Error(`Region pagination ${id} tidak ditemukan pada respons.`);
            return regionBaru;
        });

        const sisaTampil = WAKTU_SKELETON_MIN - (performance.now() - mulai);
        if (sisaTampil > 0) {
            await new Promise((selesai) => window.setTimeout(selesai, sisaTampil));
        }

        await Promise.all(state.map(({ skeleton }) => tungguSkeletonKeluar(skeleton)));
        state.forEach(({ region, skeleton }, indeks) => {
            const regionBaru = pembaruan[indeks];
            region.innerHTML = regionBaru.innerHTML;
            region.querySelectorAll('[data-reveal]').forEach((elemen) => elemen.classList.add('is-visible'));
            region.dataset.paginationUrl = url.toString();
            tampilkanDataBaru(region);
            skeleton.remove();
        });

        if (dorong && !samaAlamat(window.location.href, url.toString())) {
            window.history.pushState({ saskansaPagination: true }, '', url);
        }

        state.forEach(({ region }) => {
            document.dispatchEvent(new CustomEvent('saskansa:pagination:updated', {
                detail: { region, url: url.toString() },
            }));
        });
    } catch (error) {
        state.forEach(({ region, isiAwal, skeleton }) => {
            skeleton.remove();
            region.innerHTML = isiAwal;
        });
        window.saskansaKelasSelector?.refresh?.();
        if (error.name !== 'AbortError') {
            window.saskansaToast?.error('Gagal memuat halaman. Silakan coba lagi.', 'Terjadi Kesalahan');
        }
    } finally {
        state.forEach(({ region }) => {
            if (statusRegion.get(region)?.pengendali === pengendali) {
                statusRegion.set(region, { sedangMuat: false, pengendali: null });
            }
            region.classList.remove('saskansa-pagination-sedang-muat');
            region.removeAttribute('aria-busy');
        });
    }
};

const muatRegion = async (region, target, { dorong = false, paksa = false } = {}) => {
    const sebelumnya = statusRegion.get(region);
    if (sebelumnya?.sedangMuat) {
        if (!paksa) return;
        sebelumnya.pengendali?.abort();
    }

    const url = new URL(target, window.location.href);
    const pengendali = new AbortController();
    const isiAwal = region.innerHTML;
    const skeleton = buatSkeleton(region, target);
    const mulai = performance.now();

    statusRegion.set(region, { sedangMuat: true, pengendali });
    region.setAttribute('aria-busy', 'true');
    region.classList.add('saskansa-pagination-sedang-muat');
    region.replaceChildren(skeleton);

    try {
        const tanggapan = await fetch(url, {
            credentials: 'same-origin',
            headers: {
                Accept: 'text/html,application/xhtml+xml',
                'X-Requested-With': 'XMLHttpRequest',
                'X-Saskansa-Pagination': '1',
            },
            signal: pengendali.signal,
        });

        if (!tanggapan.ok) throw new Error(`HTTP ${tanggapan.status}`);

        if (tanggapan.redirected && /\/login(?:\/|$|\?)/.test(new URL(tanggapan.url).pathname)) {
            region.innerHTML = isiAwal;
            window.location.assign(tanggapan.url);
            return;
        }

        const dokumen = new DOMParser().parseFromString(await tanggapan.text(), 'text/html');
        const id = region.dataset.paginationRegion;
        const regionBaru = Array.from(dokumen.querySelectorAll('[data-pagination-region]'))
            .find((calon) => calon.dataset.paginationRegion === id);

        if (!regionBaru) throw new Error('Region pagination tidak ditemukan pada respons.');

        const sisaTampil = WAKTU_SKELETON_MIN - (performance.now() - mulai);
        if (sisaTampil > 0) {
            await new Promise((selesai) => window.setTimeout(selesai, sisaTampil));
        }

        await tungguSkeletonKeluar(skeleton);
        region.innerHTML = regionBaru.innerHTML;
        ['paginationTotal', 'paginationPerPage'].forEach((atribut) => {
            if (regionBaru.dataset[atribut] !== undefined) region.dataset[atribut] = regionBaru.dataset[atribut];
        });
        region.querySelectorAll('[data-reveal]').forEach((elemen) => elemen.classList.add('is-visible'));
        region.dataset.paginationUrl = url.toString();
        tampilkanDataBaru(region);

        if (dorong && !samaAlamat(window.location.href, url.toString())) {
            window.history.pushState({ saskansaPagination: true }, '', url);
        }

        document.dispatchEvent(new CustomEvent('saskansa:pagination:updated', {
            detail: { region, url: url.toString() },
        }));
    } catch (error) {
        region.innerHTML = isiAwal;
        window.saskansaKelasSelector?.refresh?.();
        if (error.name !== 'AbortError') {
            window.saskansaToast?.error('Gagal memuat halaman. Silakan coba lagi.', 'Terjadi Kesalahan');
        }
    } finally {
        if (statusRegion.get(region)?.pengendali === pengendali) {
            statusRegion.set(region, { sedangMuat: false, pengendali: null });
        }
        delete region.dataset.paginationPendingTotal;
        region.classList.remove('saskansa-pagination-sedang-muat');
        region.removeAttribute('aria-busy');
    }
};

window.saskansaPagination = {
    ...window.saskansaPagination,
    muatUlangRegion: (region) => {
        if (!region || typeof region.dataset === 'undefined') return;
        return muatRegion(region, new URL(region.dataset.paginationUrl || window.location.href), { dorong: false });
    },
};

const inisialisasiRegion = () => {
    document.querySelectorAll('[data-pagination-region]').forEach((region) => {
        if (!region.dataset.paginationUrl) region.dataset.paginationUrl = window.location.href;
    });
};

document.addEventListener('click', (acara) => {
    if (acara.defaultPrevented || acara.button !== 0 || acara.metaKey || acara.ctrlKey || acara.shiftKey || acara.altKey) return;

    const halamanAsync = acara.target.closest('[data-pagination-async]');
    if (halamanAsync && penanganHalaman.has(halamanAsync)) {
        const pautanAsync = acara.target.closest('[data-pagination-link], [data-pagination-native] a, [data-pagination-filter]');

        if (pautanAsync instanceof HTMLAnchorElement && pautanAsync.target !== '_blank') {
            acara.preventDefault();
            const urlAsync = new URL(pautanAsync.href, window.location.href);
            if (pautanAsync.matches('[data-pagination-filter]')) bersihkanParameterHalaman(urlAsync);
            navigasiHalamanAsync({ url: urlAsync, root: halamanAsync });
            return;
        }
    }

    const muatRegions = async (regions, target, opsi = {}) => {
        const unik = [...new Set(regions.filter(Boolean))];
        if (unik.length === 0) return;
        if (unik.length === 1) {
            await muatRegion(unik[0], target, opsi);
            return;
        }
        await muatBanyakRegion(unik, target, opsi);
    };

    const pautanFilter = acara.target.closest('[data-pagination-filter]');
    if (pautanFilter instanceof HTMLAnchorElement && pautanFilter.target !== '_blank') {
        const regionFilter = dapatkanRegionTarget(pautanFilter);
        if (regionFilter.length === 0) return;
        acara.preventDefault();
        if (pautanFilter.dataset.paginationFilterTotal !== undefined) {
            regionFilter.forEach((region) => {
                region.dataset.paginationPendingTotal = pautanFilter.dataset.paginationFilterTotal;
            });
        }
        muatRegions(regionFilter, bersihkanParameterHalaman(new URL(pautanFilter.href, window.location.href)), { dorong: true });
        return;
    }

    const pautan = acara.target.closest('[data-pagination-link], [data-pagination-native] a');
    if (!(pautan instanceof HTMLAnchorElement) || pautan.target === '_blank') return;

    const region = dapatkanRegionTarget(pautan);
    if (region.length === 0) return;

    acara.preventDefault();
    muatRegions(region, new URL(pautan.href, window.location.href), { dorong: true });
});

document.addEventListener('submit', (acara) => {
    const formulir = acara.target;
    if (!(formulir instanceof HTMLFormElement) || !formulir.matches('[data-pagination-filter]')) return;
    if ((formulir.method || 'get').toLowerCase() !== 'get') return;

    const regions = dapatkanRegionTarget(formulir);
    if (regions.length === 0) return;

    acara.preventDefault();
    const url = new URL(formulir.action || window.location.href, window.location.href);
    new FormData(formulir).forEach((nilai, kunci) => {
        if (typeof nilai === 'string') url.searchParams.set(kunci, nilai);
    });
    const target = bersihkanParameterHalaman(url);
    if (regions.length === 1) {
        muatRegion(regions[0], target, { dorong: true });
    } else {
        muatBanyakRegion(regions, target, { dorong: true });
    }
});

window.addEventListener('popstate', () => {
    const url = new URL(window.location.href);
    const perluMuat = Array.from(document.querySelectorAll('[data-pagination-region]'))
        .filter((region) => region.dataset.paginationUrl && !samaAlamat(region.dataset.paginationUrl, url.toString()));

    if (perluMuat.length === 1) {
        muatRegion(perluMuat[0], url, { paksa: true });
    } else if (perluMuat.length > 1) {
        muatBanyakRegion(perluMuat, url, { paksa: true });
    }

    document.querySelectorAll('[data-pagination-async]').forEach((root) => {
        if (penanganHalaman.has(root) && root.dataset.paginationUrl && !samaAlamat(root.dataset.paginationUrl, url.toString())) {
            navigasiHalamanAsync({ url, root, paksa: true });
        }
    });
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', inisialisasiRegion);
} else {
    inisialisasiRegion();
}
