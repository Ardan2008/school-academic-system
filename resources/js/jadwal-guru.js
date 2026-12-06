const HARI_URUTAN = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
const NAMA_BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

const elemen = (selector, induk = document) => induk.querySelector(selector);
const daftarElemen = (selector, induk = document) => Array.from(induk.querySelectorAll(selector));

const bacaJson = (root, kunci, bawaan) => {
    try {
        const nilai = JSON.parse(root.dataset[kunci] ?? '');
        return nilai ?? bawaan;
    } catch {
        return bawaan;
    }
};

const setTeks = (el, nilai) => {
    if (el && el.textContent !== String(nilai)) el.textContent = String(nilai);
};

const normalTeks = (nilai) => String(nilai ?? '').trim().toLowerCase().replace(/\s+/g, ' ');

const menitDari = (jam) => {
    const bagian = String(jam ?? '').split(':');
    if (bagian.length < 2) return Number.NaN;
    const jamAngka = Number(bagian[0]);
    const menitAngka = Number(bagian[1]);
    if (!Number.isFinite(jamAngka) || !Number.isFinite(menitAngka)) return Number.NaN;
    return jamAngka * 60 + menitAngka;
};

    const menitJamPelajaran = (waktu) => {
        const cocok = String(waktu ?? '').match(/^(?:([01]\d|2[0-3])):([0-5]\d)$/);
        return cocok ? Number(cocok[1]) * 60 + Number(cocok[2]) : null;
    };

    const durasiJamPelajaran = (mulai, selesai) => {
        const menitMulai = menitJamPelajaran(mulai);
        const menitSelesai = menitJamPelajaran(selesai);
        if (menitMulai === null || menitSelesai === null || menitSelesai <= menitMulai) return '';
        return `${menitSelesai - menitMulai} menit`;
    };

const waktuJakarta = () => {
    const bagian = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date());
    const ambil = (jenis) => bagian.find((item) => item.type === jenis)?.value ?? '';

    return {
        iso: `${ambil('year')}-${ambil('month')}-${ambil('day')}`,
        jam: `${ambil('hour')}:${ambil('minute')}`,
    };
};

const jamSekarang = () => waktuJakarta().jam;

const tanggalIsoLokal = (tanggal) => [
    tanggal.getUTCFullYear(),
    String(tanggal.getUTCMonth() + 1).padStart(2, '0'),
    String(tanggal.getUTCDate()).padStart(2, '0'),
].join('-');

const tanggalPendek = (tanggal) => `${String(tanggal.getUTCDate()).padStart(2, '0')} ${NAMA_BULAN[tanggal.getUTCMonth()]}`;

const teksHitungMundur = (menit) => {
    const nilai = Math.max(0, Math.round(Number(menit) || 0));
    const jam = Math.floor(nilai / 60);
    const sisa = nilai % 60;

    return jam > 0 ? `Mulai dalam ${jam} jam ${sisa} menit` : `Mulai dalam ${sisa} menit`;
};

const pesanGalat = (hasil, bawaan) => {
    if (hasil && typeof hasil.message === 'string' && hasil.message.trim() !== '') return hasil.message;
    const daftar = hasil?.errors;
    if (daftar && typeof daftar === 'object') {
        const pertama = Object.values(daftar)[0];
        if (Array.isArray(pertama) && pertama.length > 0) return String(pertama[0]);
        if (typeof pertama === 'string') return pertama;
    }
    return bawaan;
};

const notifikasi = (pesan, sukses = true) => {
    if (window.saskansaToast) {
        window.saskansaToast[sukses ? 'success' : 'error'](pesan, sukses ? 'Berhasil' : 'Gagal');
        return;
    }
    if (window.Swal) {
        window.Swal.fire({
            icon: sukses ? 'success' : 'error',
            title: sukses ? 'Berhasil' : 'Gagal',
            text: pesan,
            toast: !sukses ? undefined : true,
        });
        return;
    }
    window.alert(pesan);
};

const konfirmasi = async (judul, teks) => {
    if (konfirmasiPopupJadwal.tersedia()) {
        return konfirmasiPopupJadwal.minta({
            judul,
            teks,
            ikon: 'batalkan',
            labelYa: 'Ya, lanjutkan',
        });
    }
    if (!window.Swal) return window.confirm(`${judul}\n\n${teks}`);
    const hasil = await window.Swal.fire({
        icon: 'question',
        title: judul,
        text: teks,
        showCancelButton: true,
        confirmButtonText: 'Ya, lanjutkan',
        cancelButtonText: 'Batal',
    });
    return Boolean(hasil.isConfirmed);
};

const mintaKonfirmasiPopup = ({ judul, teks, ikon = 'simpan', labelYa = 'Ya, Simpan', variant = null, labelTidak = 'Tidak' }) => new Promise((resolve) => {
    const modal = elemen('#jadwal-confirm-modal');
    if (!modal) {
        resolve(window.confirm(`${judul}\n\n${teks}`));
        return;
    }

    const judulEl = elemen('[data-confirm-title]', modal);
    const teksEl = elemen('[data-confirm-text]', modal);
    const tombolTidak = elemen('[data-confirm-no]', modal);
    const tombolYa = elemen('[data-confirm-yes]', modal);
    const labelYaEl = elemen('[data-confirm-yes-label]', modal) || tombolYa;
    const backdrop = elemen('[data-confirm-backdrop]', modal);
    const ikonWrap = elemen('[data-confirm-icon-wrap]', modal);
    const ikonMap = {
        simpan: elemen('[data-confirm-ikon="simpan"]', modal),
        hapus: elemen('[data-confirm-ikon="hapus"]', modal),
        batalkan: elemen('[data-confirm-ikon="batalkan"]', modal),
        keluar: elemen('[data-confirm-ikon="keluar"]', modal),
        aman: elemen('[data-confirm-ikon="aman"]', modal),
    };
    const tombolNavigasi = [tombolTidak, tombolYa].filter(Boolean);
    const fokusAwal = document.activeElement;
    let indeksNavigasi = 1;
    let selesai = false;
    let sibuk = false;
    const destruktif = variant ? variant === 'danger' : ['hapus', 'keluar', 'batalkan'].includes(ikon);

    const aturFokus = (indeks, pindah = true) => {
        if (tombolNavigasi.length === 0) return;
        indeksNavigasi = (indeks + tombolNavigasi.length) % tombolNavigasi.length;
        tombolNavigasi.forEach((tombol, i) => {
            tombol.classList.toggle('jgconfirm-key-selected', i === indeksNavigasi);
        });
        if (pindah) tombolNavigasi[indeksNavigasi].focus();
    };

    const setSibuk = (nilai) => {
        sibuk = Boolean(nilai);
        [tombolTidak, tombolYa].forEach((btn) => {
            if (!btn) return;
            btn.disabled = sibuk;
            btn.classList.toggle('opacity-60', sibuk);
            btn.classList.toggle('pointer-events-none', sibuk);
        });
        if (labelYaEl) labelYaEl.textContent = sibuk ? 'Memproses...' : labelYa;
    };

    const tutup = (hasil) => {
        if (selesai || sibuk) return;
        selesai = true;

        modal.dataset.open = 'false';
        modal.setAttribute('aria-hidden', 'true');
        const kunci = () => modal.setAttribute('inert', '');
        modal.addEventListener('transitionend', kunci, { once: true });
        window.setTimeout(kunci, 400);

        document.removeEventListener('keydown', padaKeydown);
        tombolTidak?.removeEventListener('click', padaTidak);
        tombolYa?.removeEventListener('click', padaYa);
        backdrop?.removeEventListener('click', padaTidak);

        fokusAwal?.focus?.();
        resolve(hasil);
    };

    const padaTidak = () => tutup(false);
    const padaYa = () => tutup(true);
    const padaKeydown = (event) => {
        if (modal.dataset.open !== 'true') return;

        if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) {
            event.preventDefault();
            aturFokus(indeksNavigasi === 0 ? 1 : 0);
            return;
        }

        if (event.key === 'Enter') {
            event.preventDefault();
            tombolNavigasi[indeksNavigasi]?.click();
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            padaTidak();
        }
    };

    if (judulEl) judulEl.textContent = judul;
    if (teksEl) teksEl.textContent = teks;
    Object.entries(ikonMap).forEach(([k, el]) => el?.classList.toggle('hidden', k !== ikon));
    ikonWrap?.classList.toggle('bg-red-50', destruktif);
    ikonWrap?.classList.toggle('text-red-600', destruktif);
    ikonWrap?.classList.toggle('bg-blue-50', !destruktif);
    ikonWrap?.classList.toggle('text-primary-60', !destruktif);
    tombolYa?.classList.toggle('bg-red-600', destruktif);
    tombolYa?.classList.toggle('hover:bg-red-700', destruktif);
    tombolYa?.classList.toggle('focus-visible:outline-red-700', destruktif);
    tombolYa?.classList.toggle('bg-primary-60', !destruktif);
    tombolYa?.classList.toggle('hover:bg-primary-70', !destruktif);
    tombolYa?.classList.toggle('focus-visible:outline-primary-70', !destruktif);
    if (labelYaEl) labelYaEl.textContent = labelYa;
    if (tombolTidak) tombolTidak.textContent = labelTidak;
    setSibuk(false);

    modal.removeAttribute('inert');
    modal.setAttribute('aria-hidden', 'false');
    requestAnimationFrame(() => { modal.dataset.open = 'true'; });
    window.setTimeout(() => aturFokus(destruktif ? 0 : 1), 30);

    tombolTidak?.addEventListener('click', padaTidak);
    tombolYa?.addEventListener('click', padaYa);
    backdrop?.addEventListener('click', padaTidak);
    document.addEventListener('keydown', padaKeydown);
});

const mintaKonfirmasiSimpan = (judul, teks) => new Promise((resolve) => {
    resolve(mintaKonfirmasiPopup({ judul, teks }));
});

export const konfirmasiPopupJadwal = {
    tersedia: () => Boolean(elemen('[data-konfirmasi-popup="standar"] #jadwal-confirm-modal')),
    minta: mintaKonfirmasiPopup,
};

function initJadwalGuru() {
    const root = elemen('[data-jadwal-page]');
    if (!root || root.dataset.jgInit === '1') return;
    root.dataset.jgInit = '1';

    const items = bacaJson(root, 'items', []);
    const timelineItems = bacaJson(root, 'timelineItems', items);
    const semuaItems = bacaJson(root, 'semuaItems', items);
    const hariAktif = bacaJson(root, 'hariAktif', []);
    const daftarSesi = bacaJson(root, 'sesi', []);
    const rentangOperasional = bacaJson(root, 'rentangOperasional', {});
    const tanggalAwal = bacaJson(root, 'tanggal', {});
    let grupBentrok = bacaJson(root, 'bentrok', []);
    let daftarSaran = bacaJson(root, 'saran', []);
    const adminSearch = root.dataset.role === 'admin';
    const teksCariItem = (item) => [
        item.guru,
        item.mapel,
        item.kelas,
        item.jurusan,
        item.jurusan_singkat,
        item.ruang,
        String(item.rombel_key ?? '').replace('|', ' '),
        `${item.kelas ?? ''} ${item.jurusan_singkat ?? ''}`,
        `${item.jurusan_singkat ?? ''} ${item.kelas ?? ''}`,
    ].filter(Boolean).join(' ').toLowerCase().replace(/\s+/g, ' ');
    const petaCari = new Map([...items, ...timelineItems].map((item) => [String(item.id), teksCariItem(item)]));
    const storeUrl = root.dataset.storeUrl || root.dataset.intentUrl || '';
    const intentUrl = root.dataset.intentUrl || storeUrl;
    const updateTemplate = root.dataset.updateTemplate;
    const csrf = elemen('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
    const overlayForm = elemen('[data-form-overlay]', root);
    const overlayPenyesuaian = elemen('[data-adjust-overlay]', root);
    const form = elemen('#jadwal-form', root);
    const query = new URLSearchParams(window.location.search);

    const viewTersimpan = (() => {
        try {
            return window.localStorage.getItem(`saskansa.jadwal.view.${root.dataset.role ?? 'guru'}`) ?? '';
        } catch {
            return '';
        }
    })();

    const tampilanBawaan = window.matchMedia('(max-width: 640px)').matches ? 'hari' : 'minggu';
    const viewDariQuery = query.get('view') ?? '';
    const menitServerAwal = menitDari(root.dataset.now);
    const menitBrowserAwal = menitDari(jamSekarang());
    const penyesuaiWaktu = Number.isFinite(menitServerAwal) && Number.isFinite(menitBrowserAwal)
        ? menitServerAwal - menitBrowserAwal
        : 0;
    const jamSistem = () => {
        const menit = menitDari(jamSekarang()) + penyesuaiWaktu;
        if (!Number.isFinite(menit)) return root.dataset.now || jamSekarang();
        const total = ((Math.round(menit) % 1440) + 1440) % 1440;

        return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
    };
    const state = {
        view: ['minggu', 'hari', 'daftar'].includes(viewDariQuery)
            ? viewDariQuery
            : (['minggu', 'hari', 'daftar'].includes(viewTersimpan) ? viewTersimpan : tampilanBawaan),
        hariFokus: hariAktif.includes(root.dataset.hariAwal)
            ? root.dataset.hariAwal
            : (hariAktif.includes(root.dataset.hariIni) ? root.dataset.hariIni : (hariAktif[0] ?? '')),
        hariUrl: root.dataset.hariAwal || '',
        filter: 'semua',
        cari: adminSearch ? normalTeks(elemen('[data-cari="utama"]', root)?.value ?? '') : '',
        tampilkanKosong: false,
        weekOffset: 0,
        jam: jamSistem(),
        cekToken: 0,
        cekTimer: null,
        ruangToken: 0,
        ruangMemuat: false,
        roomIdPilihan: '',
        penugasanToken: 0,
        penugasanMemuat: false,
        penugasanAktif: [],
    };

    const cocokCariItem = (item) => !adminSearch || state.cari === '' || (petaCari.get(String(item.id)) ?? '').includes(state.cari);

    const cocokCariElemen = (el) => {
        if (!adminSearch || state.cari === '') return true;
        const id = String(el.dataset.id ?? '');
        if (id !== '' && petaCari.has(id)) return petaCari.get(id).includes(state.cari);

        return normalTeks(el.dataset.search ?? '').includes(state.cari);
    };

    const itemsCari = () => items.filter(cocokCariItem);
    const timelineCari = () => timelineItems.filter(cocokCariItem);

    const simpanTampilan = () => {
        try {
            window.localStorage.setItem(`saskansa.jadwal.view.${root.dataset.role ?? 'guru'}`, state.view);
        } catch {
            return;
        }
        const url = new URL(window.location.href);
        url.searchParams.set('view', state.view);
        if (state.hariUrl) url.searchParams.set('hari', state.hariUrl);
        else url.searchParams.delete('hari');
        window.history.replaceState({}, '', url.toString());

        if (!tombolEkspor?.dataset.exportUrl) return;
        const urlEkspor = new URL(tombolEkspor.dataset.exportUrl, window.location.origin);
        if (state.hariUrl) urlEkspor.searchParams.set('hari', state.hariUrl);
        else urlEkspor.searchParams.delete('hari');
        tombolEkspor.dataset.exportUrl = urlEkspor.toString();
    };

    const kunciBody = () => {
        document.body.style.overflow = 'hidden';
    };

    const lepasBody = () => {
        if (daftarElemen('.jg-overlay[data-open="true"]', root).length > 0) return;
        document.body.style.overflow = '';
    };

    const bukaOverlay = (overlay) => {
        if (!overlay) return;
        overlay.removeAttribute('inert');
        overlay.dataset.open = 'true';
        overlay.setAttribute('aria-hidden', 'false');
        kunciBody();
        window.setTimeout(() => elemen('button, input, select', overlay)?.focus(), 40);
    };

    const tutupOverlay = (overlay) => {
        if (!overlay) return;
        overlay.dataset.open = 'false';
        overlay.setAttribute('aria-hidden', 'true');
        overlay.setAttribute('inert', '');
        lepasBody();
    };

    const terapkanTampilan = () => {
        daftarElemen('[data-view-pilih]', root).forEach((tombol) => {
            tombol.setAttribute('aria-pressed', tombol.dataset.viewPilih === state.view ? 'true' : 'false');
        });
        daftarElemen('[data-view-panel]', root).forEach((panel) => {
            panel.hidden = panel.dataset.viewPanel !== state.view;
        });
    };

    let gulirTampilanFrame = 0;

    const panelTampilan = (mode) => daftarElemen(`[data-view-panel="${mode}"]`, root)
        .find((panel) => mode !== 'hari' || panel.getClientRects().length > 0) ?? null;

    const gulirKeTampilan = (mode) => {
        panelTampilan(mode)?.scrollIntoView({ behavior: 'smooth', block: 'start', inline: 'nearest' });
    };

    const jadwalkanGulirTampilan = (mode) => {
        if (gulirTampilanFrame) window.cancelAnimationFrame(gulirTampilanFrame);
        gulirTampilanFrame = window.requestAnimationFrame(() => {
            gulirTampilanFrame = 0;
            gulirKeTampilan(mode);
        });
    };

    const terapkanFilterGrid = () => {
        const kelas = elemen('[data-filter-kelas]', root)?.value ?? '';
        const status = elemen('[data-filter-status]', root)?.value ?? '';

        daftarElemen('[data-jadwal-chip], [data-conflict-box]', root).forEach((el) => {
            const kelasCocok = kelas === '' || el.dataset.kelasKey === '*' || el.dataset.kelasKey === kelas;
            const statusCocok = status === '' || el.dataset.status === status;
            el.hidden = !(kelasCocok && statusCocok && cocokCariElemen(el));
        });

        daftarElemen('[data-day-count]', root).forEach((label) => {
            const hari = label.dataset.dayCount;
            const jumlah = daftarElemen('[data-grid-cell]', root)
                .filter((sel) => sel.dataset.cellHari === hari)
                .reduce((total, sel) => total
                    + daftarElemen('[data-jadwal-chip]:not([hidden])', sel).length
                    + daftarElemen('[data-conflict-box]:not([hidden])', sel)
                        .reduce((isi, kotak) => isi + Number(kotak.dataset.jumlah ?? 0), 0), 0);
            setTeks(label, jumlah);

            const kepala = label.closest('[data-day-head]');
            if (kepala) {
                const tanggal = elemen(`[data-day-date="${hari}"]`, kepala)?.textContent?.trim() ?? '';
                kepala.title = `${hari}, ${tanggal} · ${jumlah} jadwal`;
            }
        });

        terapkanSesiKosong();
    };

    const terapkanSesiKosong = () => {
        const tampilkan = elemen('[data-toggle-empty-session]', root)?.checked ?? state.tampilkanKosong;
        const jam = menitDari(state.jam);
        const grupSesi = new Map();

        daftarElemen('[data-sesi-baris]', root).forEach((el) => {
            const kunci = String(el.dataset.sesiBaris ?? '');
            if (!grupSesi.has(kunci)) grupSesi.set(kunci, []);
            grupSesi.get(kunci).push(el);
        });

        grupSesi.forEach((elemenSesi, kunci) => {
            const adaIsi = elemenSesi.some((el) => elemen(
                '[data-jadwal-chip]:not([hidden]), [data-conflict-box]:not([hidden])',
                el,
            ));
            const memuatSekarang = state.weekOffset === 0 && elemenSesi.some((el) => {
                if (el.dataset.cellHari !== root.dataset.hariIni) return false;
                const mulai = menitDari(el.dataset.cellMulai);
                const selesai = menitDari(el.dataset.cellSelesai);

                return Number.isFinite(mulai) && Number.isFinite(selesai)
                    && jam >= mulai && jam <= selesai;
            });
            const tampil = tampilkan || adaIsi || memuatSekarang;

            elemenSesi.forEach((el) => {
                el.dataset.sesiKosong = adaIsi ? '0' : '1';
                el.hidden = !tampil;
            });
        });

        const elemenLuar = daftarElemen('[data-luar-row]', root);
        const adaLuar = elemenLuar.some((el) => elemen(
            '[data-jadwal-chip]:not([hidden]), [data-conflict-box]:not([hidden])',
            el,
        ));
        elemenLuar.forEach((el) => {
            el.hidden = !adaLuar;
        });
    };

    const terapkanFilterDaftar = () => {
        const panelDaftar = elemen('[data-view-panel="daftar"]', root) ?? root;
        const hari = elemen('[data-list-hari]', panelDaftar)?.value ?? '';
        const kelas = elemen('[data-list-kelas]', panelDaftar)?.value ?? '';
        const cari = adminSearch ? state.cari : normalTeks(elemen('[data-list-search]', panelDaftar)?.value ?? '');

        // Filter klien ini hanya untuk daftar interaktif pada panel Daftar.
        // Tabel Admin utama memakai pagination/filter server dan juga punya
        // data-list-row, tetapi tidak memiliki atribut filter klien seperti hari/kelas.
        daftarElemen('[data-list-row]', panelDaftar).forEach((baris) => {
            const statusCocok = state.filter === 'semua' || baris.dataset.status === state.filter;
            const hariCocok = hari === '' || baris.dataset.hari === hari;
            const kelasCocok = kelas === '' || baris.dataset.kelasKey === kelas;
            const cariCocok = cari === '' || (adminSearch
                ? cocokCariElemen(baris)
                : normalTeks(baris.dataset.search ?? '').includes(cari));
            baris.hidden = !(statusCocok && hariCocok && kelasCocok && cariCocok);
        });

        daftarElemen('[data-day-group]', panelDaftar).forEach((grup) => {
            const adaBaris = daftarElemen('[data-list-row]', grup).some((baris) => !baris.hidden);
            grup.hidden = !adaBaris;
        });

        daftarElemen('[data-list-filter]', panelDaftar).forEach((tombol) => {
            const aktif = tombol.dataset.listFilter === state.filter;
            tombol.setAttribute('aria-pressed', aktif ? 'true' : 'false');
            tombol.style.outline = aktif ? '2px solid rgba(26,107,219,.28)' : '';
        });

        const kosongDaftar = elemen('[data-cari-kosong]', panelDaftar);
        if (kosongDaftar) {
            const adaBaris = daftarElemen('[data-list-row]', panelDaftar).some((baris) => !baris.hidden);
            kosongDaftar.hidden = !adminSearch || cari === '' || adaBaris;
        }
    };

    const terapkanCariItemLive = () => {
        if (!adminSearch) return;
        daftarElemen('[data-timeline] [data-live-item], [data-agenda-list] [data-live-item]', root).forEach((el) => {
            el.hidden = !cocokCariElemen(el);
        });
    };

    const perbaruiEmptyCari = () => {
        const kosong = elemen('[data-cari-kosong-global]', root);
        const konten = elemen('[data-cari-konten]', root);
        const tidakAda = adminSearch && state.cari !== '' && itemsCari().length === 0;
        if (kosong) kosong.hidden = !tidakAda;
        if (konten) konten.hidden = tidakAda;
    };

    const sinkronkanRingkasan = () => {
        setTeks(elemen('[data-banner-saran]', root), daftarSaran.length);
        setTeks(
            elemen('[data-banner-bentrok]', root),
            grupBentrok.reduce((total, grup) => total + (Array.isArray(grup.konflik) ? grup.konflik.length : 1), 0)
        );

        const sumber = itemsCari();
        const nilaiStatistik = {
            total: sumber.length,
            kelas: new Set(sumber.map((item) => item.rombel_key).filter(Boolean)).size,
            mapel: new Set(sumber.map((item) => item.mapel_id).filter(Boolean)).size,
            guru: new Set(sumber.map((item) => item.guru_id).filter(Boolean)).size,
            hari_ini: sumber.filter((item) => item.hari === root.dataset.hariIni).length,
        };

        Object.entries(nilaiStatistik).forEach(([kunci, nilai]) => {
            const target = elemen(`[data-stat="${kunci}"]`, root);
            setTeks(target, nilai);
            if (target) target.dataset.count = String(nilai);
        });
    };

    const posisiHari = (nama) => {
        const posisi = HARI_URUTAN.indexOf(nama);

        return posisi < 0 ? HARI_URUTAN.length : posisi;
    };

    const jadwalBerikutnya = (semua, sekarang) => {
        if (state.weekOffset < 0) return null;
        const posisiHariIni = posisiHari(root.dataset.hariIni);

        return semua
            .filter((item) => {
                const mulai = menitDari(item.mulai);
                if (! Number.isFinite(mulai)) return false;
                if (state.weekOffset > 0) return true;
                const posisi = posisiHari(item.hari);

                return posisi > posisiHariIni || (posisi === posisiHariIni && mulai > sekarang);
            })
            .sort((a, b) => posisiHari(a.hari) - posisiHari(b.hari)
                || menitDari(a.mulai) - menitDari(b.mulai))[0] ?? null;
    };

    const selisihMenuju = (item, sekarang) => {
        const posisi = posisiHari(item.hari);
        const posisiHariIni = posisiHari(root.dataset.hariIni);
        const hariLain = posisi < posisiHariIni ? posisi + 7 - posisiHariIni : posisi - posisiHariIni;

        return menitDari(item.mulai) - sekarang
            + (hariLain + (state.weekOffset * 7)) * 1440;
    };

    const perbaruiLive = (hariFokus) => {
        const sekarang = menitDari(state.jam);
        const semuaItem = timelineCari();
        const itemHariIni = semuaItem
            .filter((item) => item.hari === root.dataset.hariIni)
            .sort((a, b) => menitDari(a.mulai) - menitDari(b.mulai));

        const berjalan = itemHariIni.find((item) => {
            const mulai = menitDari(item.mulai);
            const selesai = menitDari(item.selesai);
            return Number.isFinite(mulai) && Number.isFinite(selesai) && sekarang >= mulai && sekarang <= selesai;
        });
        const berikutnya = berjalan !== null ? null : jadwalBerikutnya(semuaItem, sekarang);
        const selesaiHari = itemHariIni.length > 0 && berjalan === null
            && ! itemHariIni.some((item) => menitDari(item.mulai) > sekarang);
        const selesai = selesaiHari && berikutnya === null;
        const fokus = berjalan ?? berikutnya ?? (selesaiHari ? itemHariIni[itemHariIni.length - 1] : null);

        daftarElemen('[data-live-card]', root).forEach((kartu) => {
            const statusTeks = elemen('[data-live-status-text]', kartu);
            const titik = elemen('[data-live-status] span', kartu);
            const namaJurusan = {
                RPL: 'Rekayasa Perangkat Lunak',
                TKJ: 'Teknik Komputer Jaringan',
            };
            const jurusan = fokus
                ? (namaJurusan[fokus.jurusan_singkat] ?? (fokus.jurusan !== '' ? fokus.jurusan : 'Semua Jurusan'))
                : '';

            setTeks(statusTeks, berjalan ? 'Sedang berlangsung'
                : (berikutnya ? 'Berikutnya · '+(berikutnya.hari || '')
                    : (selesai ? 'Selesai hari ini' : 'Tidak ada jadwal')));
            if (titik) titik.style.background = berjalan ? '#6EE7A5' : (selesai ? '#8A98AC' : (fokus ? '#FDE68A' : '#8A98AC'));
            setTeks(elemen('[data-live-sesi]', kartu), fokus ? fokus.sesi_label : 'Belum ada jadwal');
            setTeks(elemen('[data-live-kelas]', kartu), fokus ? `${fokus.kelas} · ${jurusan}` : 'Tidak ada pelajaran hari ini');
            setTeks(elemen('[data-live-mapel]', kartu), fokus
                ? `${fokus.mapel} · Ruang ${fokus.ruang !== '' ? fokus.ruang : '—'}`
                : 'Nikmati waktu kosong Anda.');
            setTeks(elemen('[data-live-start]', kartu), fokus ? fokus.mulai : '--:--');
            setTeks(elemen('[data-live-end]', kartu), fokus ? fokus.selesai : '--:--');

            let keterangan = '—';
            let persen = 0;
            if (berjalan) {
                const total = Math.max(1, menitDari(berjalan.selesai) - menitDari(berjalan.mulai));
                const lewat = Math.max(0, sekarang - menitDari(berjalan.mulai));
                persen = Math.round(Math.min(100, Math.max(0, lewat / total * 100)));
                keterangan = `Sisa ${Math.max(0, total - lewat)} menit`;
            } else if (selesai) {
                keterangan = 'Selesai hari ini';
            } else if (fokus) {
                keterangan = teksHitungMundur(selisihMenuju(fokus, sekarang));
            }
            setTeks(elemen('[data-live-sisa]', kartu), keterangan);

            const timeline = elemen('[data-mini-timeline]', kartu);
            if (!timeline) return;
            const waktuMulai = fokus ? menitDari(fokus.mulai) : Number.NaN;
            const waktuSelesai = fokus ? menitDari(fokus.selesai) : Number.NaN;
            const timelineValid = fokus !== null
                && Number.isFinite(waktuMulai)
                && Number.isFinite(waktuSelesai)
                && waktuSelesai >= waktuMulai;
            timeline.hidden = !timelineValid;
            if (!timelineValid) return;

            const stateTimeline = berjalan ? 'berjalan' : (selesai ? 'selesai' : 'menunggu');
            const persenTimeline = berjalan ? persen : (selesai ? 100 : 0);
            timeline.dataset.state = stateTimeline;
            setTeks(elemen('[data-timeline-now]', timeline), state.jam);
            setTeks(elemen('[data-timeline-start]', timeline), fokus.mulai);
            setTeks(elemen('[data-timeline-end]', timeline), fokus.selesai);
            setTeks(elemen('[data-timeline-label]', timeline), berjalan
                ? 'Sedang berlangsung'
                : (selesai ? 'Sesi telah berakhir' : 'Menunggu dimulai'));
            const timelineFill = elemen('[data-timeline-fill]', timeline);
            if (timelineFill) timelineFill.style.width = `${persenTimeline}%`;
            const timelineDot = elemen('[data-timeline-dot]', timeline);
            if (timelineDot) timelineDot.style.left = `${persenTimeline}%`;
        });
    };

    const buatBarisRingkasan = (waktu) => {
        const baris = document.createElement('div');
        baris.className = 'jg-ringkasan-baris';
        baris.dataset.ringkasanBar = '';
        baris.dataset.waktu = waktu;

        const label = document.createElement('span');
        label.className = 'jg-ringkasan-waktu';
        label.dataset.ringkasanWaktu = '';
        label.textContent = waktu;

        const track = document.createElement('span');
        track.className = 'jg-ringkasan-track';
        track.setAttribute('aria-hidden', 'true');
        const fill = document.createElement('span');
        fill.className = 'jg-ringkasan-fill';
        fill.dataset.ringkasanFill = '';
        track.append(fill);

        const selesai = document.createElement('span');
        selesai.className = 'jg-ringkasan-selesai';
        selesai.dataset.ringkasanSelesai = '';

        baris.append(label, track, selesai);
        return baris;
    };

    const perbaruiRingkasan = (hariFokus) => {
        const kartu = elemen('[data-ringkasan-hari-ini]', root);
        if (!kartu) return;

        try {
            const itemHari = timelineCari().filter((item) => item.hari === hariFokus);
            const total = itemHari.length;
            const kelasUtama = root.dataset.sudutPandang === 'kelas';
            const jumlahKelas = kelasUtama
                ? new Set(itemHari.map((item) => item.mapel_id ?? item.mapel).filter(Boolean)).size
                : new Set(itemHari.map((item) => item.rombel_key).filter(Boolean)).size;
            const jumlahRuang = new Set(itemHari
                .map((item) => String(item.ruang ?? '').trim())
                .filter(Boolean)).size;

            setTeks(elemen('[data-ringkasan-total]', kartu), total);
            setTeks(elemen('[data-ringkasan-kelas-label]', kartu), kelasUtama ? 'Mata Pelajaran' : 'Kelas Terjadwal');
            setTeks(elemen('[data-ringkasan-kelas]', kartu), jumlahKelas);
            setTeks(elemen('[data-ringkasan-ruang]', kartu), jumlahRuang);
            setTeks(elemen('[data-ringkasan-badge]', kartu), `${total} Sesi`);

            const posisiHari = HARI_URUTAN.indexOf(hariFokus);
            const awal = new Date(`${root.dataset.weekStart}T00:00:00Z`);
            if (posisiHari >= 0 && !Number.isNaN(awal.getTime())) {
                awal.setUTCDate(awal.getUTCDate() + state.weekOffset * 7 + posisiHari);
                const tanggal = new Intl.DateTimeFormat('id-ID', {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric',
                    timeZone: 'UTC',
                }).format(awal);
                const targetTanggal = elemen('[data-ringkasan-tanggal]', kartu);
                if (targetTanggal && targetTanggal.textContent !== tanggal) {
                    setTeks(targetTanggal, tanggal);
                    targetTanggal.classList.remove('jg-ringkasan-fade');
                    void targetTanggal.offsetWidth;
                    targetTanggal.classList.add('jg-ringkasan-fade');
                }
            }

            const adaBentrok = itemHari.some((item) => item.bentrok || item.status === 'bentrok');
            const adaPeringatan = itemHari.some((item) => item.perlu_disesuaikan || item.di_luar_sesi)
                || daftarSaran.some((item) => item.hari === hariFokus);
            const status = elemen('[data-ringkasan-status]', kartu);
            if (status) {
                const kunci = total === 0
                    ? 'kosong'
                    : (adaBentrok ? 'bentrok' : (adaPeringatan ? 'peringatan' : 'aman'));
                status.dataset.status = kunci;
                setTeks(elemen('[data-ringkasan-status-text]', status), {
                    kosong: 'Belum ada jadwal',
                    bentrok: 'Jadwal bentrok',
                    peringatan: 'Peringatan jadwal',
                    aman: 'Jadwal tidak bentrok',
                }[kunci]);
            }

            const kosong = elemen('[data-ringkasan-kosong]', kartu);
            if (kosong) kosong.hidden = total > 0;

            const chart = elemen('[data-ringkasan-chart]', kartu);
            if (chart) {
                chart.hidden = total === 0;
                if (total > 0) {
                    const labelSesi = daftarSesi
                        .map((sesi) => String(sesi.mulai ?? '').slice(0, 5))
                        .filter(Boolean);
                    const jamSelesai = new Map();
                    daftarSesi.forEach((sesi) => {
                        const mulai = String(sesi.mulai ?? '').slice(0, 5);
                        const selesai = String(sesi.selesai ?? '').slice(0, 5);
                        if (mulai !== '' && selesai !== '' && !jamSelesai.has(mulai)) {
                            jamSelesai.set(mulai, selesai);
                        }
                    });
                    const jumlahPerWaktu = new Map();
                    itemHari.forEach((item) => {
                        const waktu = String(item.mulai ?? '').slice(0, 5);
                        if (waktu === '') return;
                        if (!labelSesi.includes(waktu)) labelSesi.push(waktu);
                        const selesaiItem = String(item.selesai ?? '').slice(0, 5);
                        if (selesaiItem !== '' && !jamSelesai.has(waktu)) {
                            jamSelesai.set(waktu, selesaiItem);
                        }
                        jumlahPerWaktu.set(waktu, (jumlahPerWaktu.get(waktu) ?? 0) + 1);
                    });
                    labelSesi.sort();
                    const maks = Math.max(1, ...jumlahPerWaktu.values());
                    setTeks(elemen('[data-ringkasan-maks]', kartu), `Maks. ${maks} sesi`);

                    const barisAda = new Map(daftarElemen('[data-ringkasan-bar]', chart)
                        .map((baris) => [baris.dataset.waktu, baris]));
                    labelSesi.forEach((waktu) => {
                        let baris = barisAda.get(waktu);
                        if (!baris) baris = buatBarisRingkasan(waktu);
                        else barisAda.delete(waktu);
                        chart.append(baris);

                        const jumlah = jumlahPerWaktu.get(waktu) ?? 0;
                        const selesai = jamSelesai.get(waktu) ?? '--:--';
                        baris.title = `${waktu} – ${selesai}`;
                        setTeks(elemen('[data-ringkasan-waktu]', baris), waktu);
                        setTeks(elemen('[data-ringkasan-selesai]', baris), selesai);
                        const fill = elemen('[data-ringkasan-fill]', baris);
                        if (fill) fill.style.width = `${jumlah > 0 ? Math.round(jumlah / maks * 100) : 0}%`;
                    });
                    barisAda.forEach((baris) => baris.remove());
                }
            }

            const galat = elemen('[data-ringkasan-error]', kartu);
            if (galat) galat.hidden = true;
        } catch {
            const galat = elemen('[data-ringkasan-error]', kartu);
            if (galat) galat.hidden = false;
        }
    };

    const perbaruiJam = () => {
        state.jam = jamSistem();
        daftarElemen('[data-now-label]', root).forEach((label) => setTeks(label, state.jam));

        const hariLive = state.weekOffset === 0 ? root.dataset.hariIni : '';
        daftarElemen('[data-live-item]', root).forEach((el) => {
            const mulai = menitDari(el.dataset.mulai);
            const selesai = menitDari(el.dataset.selesai);
            const sekarang = menitDari(state.jam);
            const live = hariLive !== ''
                && el.dataset.hari === hariLive
                && Number.isFinite(mulai) && Number.isFinite(selesai)
                && sekarang >= mulai && sekarang <= selesai;
            el.dataset.live = live ? 'true' : 'false';
            const badge = elemen('[data-live-badge]', el);
            if (badge) {
                badge.hidden = !live;
                badge.classList.toggle('hidden', !live);
            }
        });

        terapkanSesiKosong();
        daftarElemen('[data-now-line]', root).forEach((garis) => garis.remove());
        const hariIni = root.dataset.hariIni;
        if (state.weekOffset === 0 && hariAktif.includes(hariIni)) {
            const jam = menitDari(state.jam);
            const sel = daftarElemen('[data-grid-cell]', root).find((cell) => cell.dataset.cellJenis === 'sesi'
                && cell.dataset.cellHari === hariIni
                && !cell.hidden
                && jam >= menitDari(cell.dataset.cellMulai)
                && jam <= menitDari(cell.dataset.cellSelesai));
            if (sel) {
                const garis = document.createElement('div');
                garis.className = 'jg-now-line';
                garis.dataset.nowLine = '';
                const label = document.createElement('span');
                label.dataset.nowLabel = '';
                label.textContent = state.jam;
                garis.append(label);
                sel.append(garis);
            }
        }

        perbaruiLive(state.hariFokus);
    };

    const terapkanPekan = () => {
        const awal = new Date(`${root.dataset.weekStart}T00:00:00Z`);
        if (Number.isNaN(awal.getTime())) return;
        awal.setUTCDate(awal.getUTCDate() + state.weekOffset * 7);

        const tanggal = {};
        hariAktif.forEach((namaHari) => {
            const posisi = HARI_URUTAN.indexOf(namaHari);
            const hari = new Date(awal);
            hari.setUTCDate(hari.getUTCDate() + Math.max(0, posisi));
            tanggal[namaHari] = hari;
            const label = elemen(`[data-day-date="${namaHari}"]`, root);
            if (label) setTeks(label, tanggalPendek(hari));
        });

        const tanggalAktif = hariAktif.map((nama) => tanggal[nama]).filter(Boolean);
        if (tanggalAktif.length > 0) {
            const pertama = tanggalAktif[0];
            const terakhir = tanggalAktif[tanggalAktif.length - 1];
            const label = pertama.getUTCMonth() === terakhir.getUTCMonth() && pertama.getUTCFullYear() === terakhir.getUTCFullYear()
                ? `${pertama.getUTCDate()}–${terakhir.getUTCDate()} ${NAMA_BULAN[terakhir.getUTCMonth()]} ${terakhir.getUTCFullYear()}`
                : `${tanggalPendek(pertama)}–${tanggalPendek(terakhir)} ${terakhir.getFullYear()}`;
            setTeks(elemen('[data-week-label]', root), label);
        }

        const hariIniIso = root.dataset.todayIso;
        const tanggalHariIni = state.weekOffset === 0 ? hariIniIso : '';
        daftarElemen('[data-day-head]', root).forEach((kepala) => {
            const namaHari = kepala.dataset.dayHead;
            const hariIni = tanggalIsoLokal(tanggal[namaHari]) === tanggalHariIni;
            kepala.classList.toggle('jg-grid-head-today', hariIni);
            let badge = elemen('[data-today-badge]', kepala);
            if (hariIni && !badge) {
                badge = document.createElement('span');
                badge.className = 'jg-today-badge';
                badge.dataset.todayBadge = '';
                badge.textContent = 'Hari ini';
                kepala.querySelector('div')?.append(badge);
            } else if (!hariIni && badge) {
                badge.remove();
            }
        });
        daftarElemen('[data-grid-cell]', root).forEach((sel) => {
            sel.classList.toggle('jg-grid-cell-today',
                state.weekOffset === 0 && sel.dataset.cellHari === root.dataset.hariIni);
        });

        terapkanFilterGrid();
        perbaruiJam();
        perbaruiRingkasan(state.hariFokus);
    };

    const terapkanHari = (sinkronkanDaftar = false) => {
        daftarElemen('[data-day-tab]', root).forEach((tombol) => {
            tombol.setAttribute('aria-pressed', tombol.dataset.dayTab === state.hariFokus ? 'true' : 'false');
        });
        daftarElemen('[data-mobile-day]', root).forEach((tombol) => {
            tombol.setAttribute('aria-pressed', tombol.dataset.mobileDay === state.hariFokus ? 'true' : 'false');
        });
        daftarElemen('[data-timeline]', root).forEach((panel) => {
            panel.hidden = panel.dataset.timeline !== state.hariFokus;
        });
        daftarElemen('[data-mobile-item]', root).forEach((el) => {
            el.hidden = el.dataset.hari !== state.hariFokus || !cocokCariElemen(el);
        });
        daftarElemen('[data-mobile-empty]', root).forEach((el) => {
            const adaIsi = daftarElemen('[data-mobile-item]', root).some((item) => item.dataset.hari === el.dataset.hari && !item.hidden);
            el.hidden = el.dataset.hari !== state.hariFokus || adaIsi;
        });
        if (sinkronkanDaftar) {
            const pilihHari = elemen('[data-list-hari]', root);
            if (pilihHari && hariAktif.includes(state.hariFokus)) pilihHari.value = state.hariFokus;
        }
        const itemFokus = timelineCari().filter((item) => item.hari === state.hariFokus);
        setTeks(elemen('[data-mobile-count]', root), itemFokus.length);
        const perlu = itemFokus.filter((item) => item.perlu_disesuaikan).length;
        setTeks(elemen('[data-mobile-perlu]', root), perlu);
        terapkanFilterDaftar();
        perbaruiLive(state.hariFokus);
        perbaruiRingkasan(state.hariFokus);
    };

    const aturSesiTerisi = () => {
        const formHari = elemen('#jadwal-hari', form)?.value ?? '';
        const formSesi = elemen('#jadwal-sesi', form);
        const jadwalId = String(form.dataset.jadwalId ?? '');
        const terisi = new Map();

        items.forEach((item) => {
            if (item.hari !== formHari || item.sesi_id === null || String(item.id) === jadwalId) return;
            const nama = `${item.kelas}${item.jurusan_singkat !== '' ? ` ${item.jurusan_singkat}` : ''}`;
            terisi.set(String(item.sesi_id), nama);
        });

        const rentang = rentangOperasional[formHari];

        daftarElemen('[data-sesi-pilih]', form).forEach((tombol) => {
            const pemilik = terisi.get(String(tombol.dataset.id));
            const dipilih = String(formSesi?.value ?? '') === String(tombol.dataset.id);
            const luarOperasional = Boolean(rentang && rentang.mulai && rentang.selesai
                && (String(tombol.dataset.mulai ?? '') < String(rentang.mulai)
                    || String(tombol.dataset.selesai ?? '') > String(rentang.selesai)));
            tombol.disabled = luarOperasional || (root.dataset.role === 'admin' ? false : Boolean(pemilik));
            tombol.setAttribute('aria-pressed', dipilih ? 'true' : 'false');
            const status = elemen('[data-sesi-status]', tombol);
            if (status) {
                status.textContent = luarOperasional
                    ? 'Di luar jam operasional'
                    : (pemilik ? `Terisi · ${pemilik}` : (dipilih ? 'Dipilih' : 'Kosong'));
                status.style.color = luarOperasional || pemilik ? '#8A98AC' : '#0F6B3C';
            }
        });
    };

    const aturHariTerpilih = () => {
        const hari = elemen('#jadwal-hari', form)?.value ?? '';
        daftarElemen('[data-hari-pilih]', form).forEach((tombol) => {
            tombol.setAttribute('aria-pressed', tombol.dataset.hariPilih === hari ? 'true' : 'false');
        });
    };

    const buatElemen = (tag, kelas = '', teks = '') => {
        const node = document.createElement(tag);
        if (kelas) node.className = kelas;
        if (teks !== '') node.textContent = teks;
        return node;
    };

    const aturPesanRuang = (pesan = '', jenis = 'muted') => {
        if (!form) return;
        const info = elemen('[data-ruang-status]', form);
        if (!info) return;
        info.classList.remove('text-[#A3261C]', 'text-[#7A4300]', 'jg-muted');
        if (!pesan) {
            info.textContent = '';
            info.classList.add('hidden');
            return;
        }
        info.textContent = pesan;
        info.classList.add(jenis === 'error' ? 'text-[#A3261C]' : (jenis === 'warning' ? 'text-[#7A4300]' : 'jg-muted'));
        info.classList.remove('hidden');
    };

    const terapkanDaftarRuangan = (daftar, { slotLengkap = false, targetRoomId = '' } = {}) => {
        if (!form || !Array.isArray(daftar)) return;
        const select = elemen('#jadwal-ruang', form);
        if (!select) return;

        const pilihanSekarang = String(targetRoomId || state.roomIdPilihan || select.value || '');
        const pilihanLamaDom = select.value;
        let adaTersedia = false;
        let itemTerpilih = null;

        select.replaceChildren(new Option('Tanpa ruangan', ''));

        daftar.forEach((item) => {
            const idStr = String(item.id ?? '');
            if (!idStr) return;
            const adalahPilihan = pilihanSekarang !== '' && pilihanSekarang === idStr;

            if (item.tersedia) {
                select.add(new Option(String(item.kode ?? ''), idStr));
                adaTersedia = true;
                if (adalahPilihan) itemTerpilih = item;
                return;
            }

            if (adalahPilihan) {
                const suffix = item.status_ketersediaan === 'nonaktif'
                    ? ' (Nonaktif · tidak dapat digunakan)'
                    : ` (Bentrok${item.konflik_ringkas ? ` · ${item.konflik_ringkas}` : ''})`;
                select.add(new Option(`${item.kode ?? ''}${suffix}`, idStr));
                itemTerpilih = item;
            }
        });

        const opsiValid = [...select.options].some((opt) => opt.value === pilihanSekarang);
        select.value = opsiValid ? pilihanSekarang : '';
        state.roomIdPilihan = select.value;

        if (itemTerpilih && itemTerpilih.status_ketersediaan === 'nonaktif') {
            aturPesanRuang(
                `Ruangan ${itemTerpilih.kode} berstatus Nonaktif dan tidak dapat digunakan. Pilih ruangan aktif yang tersedia.`,
                'error',
            );
        } else if (itemTerpilih && itemTerpilih.status_ketersediaan === 'bentrok') {
            aturPesanRuang(
                `Ruangan ${itemTerpilih.kode} sedang digunakan${itemTerpilih.konflik_ringkas ? ` (${itemTerpilih.konflik_ringkas})` : ''} pada waktu ini. Pilih ruangan lain.`,
                'error',
            );
        } else if (slotLengkap && !adaTersedia) {
            aturPesanRuang('Tidak ada ruangan aktif yang tersedia pada hari dan sesi ini.', 'warning');
        } else if (!slotLengkap) {
            aturPesanRuang('Pilih hari dan sesi untuk menyaring ketersediaan ruangan secara langsung.', 'muted');
        } else {
            aturPesanRuang('');
        }

        if (select.value !== pilihanLamaDom) {
            window.saskansaChange?.refresh?.(form);
        }
    };

    const muatRuanganTersedia = async () => {
        if (!form || !intentUrl) return;
        const select = elemen('#jadwal-ruang', form);
        if (!select) return;

        const token = ++state.ruangToken;
        state.ruangMemuat = true;
        const hari = elemen('#jadwal-hari', form)?.value ?? '';
        const sesiId = elemen('#jadwal-sesi', form)?.value ?? '';
        const targetRoomId = String(select.value || state.roomIdPilihan || '');
        const body = new FormData();
        body.set('intent', 'ruangan-tersedia');
        body.set('tahun_ajaran', root.dataset.tahunAjaran ?? '');
        body.set('semester', root.dataset.semester ?? '');
        if (hari) body.set('hari', hari);
        if (sesiId) body.set('sesi_id', sesiId);
        if (targetRoomId) body.set('room_id', targetRoomId);
        const jadwalId = Number.parseInt(form.dataset.jadwalId || '0', 10);
        if (Number.isInteger(jadwalId) && jadwalId > 0) body.set('jadwal_id', String(jadwalId));

        aturPesanRuang('Memeriksa ketersediaan ruangan…', 'muted');

        try {
            const respons = await fetch(intentUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf,
                },
                body,
            });
            const hasil = await respons.json().catch(() => null);
            if (token !== state.ruangToken) return;
            if (!respons.ok || hasil?.status !== 'success' || !Array.isArray(hasil?.data?.ruangan)) {
                aturPesanRuang('Gagal memuat ketersediaan ruangan. Periksa koneksi lalu coba lagi.', 'error');
                return;
            }
            terapkanDaftarRuangan(hasil.data.ruangan, {
                slotLengkap: Boolean(hasil.data.slot_lengkap),
                targetRoomId,
            });
        } catch {
            if (token !== state.ruangToken) return;
            aturPesanRuang('Gagal terhubung ke server untuk memuat ruangan.', 'error');
        } finally {
            if (token === state.ruangToken) state.ruangMemuat = false;
        }
    };

    const terapkanRekomendasi = async (nilai = {}) => {
        let slotBerubah = false;
        if (nilai.sesi_id !== undefined && nilai.sesi_id !== null) {
            elemen('#jadwal-sesi', form).value = String(nilai.sesi_id);
            aturSesiTerisi();
            slotBerubah = true;
        }
        if (nilai.room_id !== undefined && nilai.room_id !== null) {
            const roomIdBaru = String(nilai.room_id);
            state.roomIdPilihan = roomIdBaru;
            const select = elemen('#jadwal-ruang', form);
            if (select) {
                if (![...select.options].some((opt) => opt.value === roomIdBaru)) {
                    await muatRuanganTersedia();
                }
                select.value = roomIdBaru;
            }
        } else if (slotBerubah) {
            await muatRuanganTersedia();
        }
        window.saskansaChange?.refresh?.(form);
        window.saskansaKelasSelector?.refresh?.(form);
        cekBentrok();
    };

    const aturCheck = ({ aman = false, status = 'idle', judul = '', pesan = '', ringkasan = '', pemeriksaan = [], konflik = [], rekomendasi = [] }) => {
        const panel = elemen('[data-check-panel]', form);
        if (!panel) return;
        const statusDiizinkan = ['idle', 'loading', 'success', 'warning', 'conflict', 'error'].includes(status)
            ? status
            : 'warning';
        const labelsStatus = {
            idle: 'Menunggu data',
            loading: 'Memeriksa…',
            success: 'Tidak ada bentrok',
            warning: 'Perlu perhatian',
            conflict: 'Bentrok terdeteksi',
            error: 'Pemeriksaan gagal',
        };
        panel.dataset.checkState = statusDiizinkan;
        setTeks(elemen('[data-check-state-label]', panel), judul || labelsStatus[statusDiizinkan]);
        setTeks(elemen('[data-check-pesan]', panel), statusDiizinkan === 'success' ? 'Jadwal aman untuk disimpan' : pesan);

        const ringkasanEl = elemen('[data-check-ringkasan]', panel);
        const bagianRingkasan = String(ringkasan ?? '').split('·').map((bagian) => bagian.trim()).filter(Boolean);
        const ringkasanAktif = bagianRingkasan.length >= 3;
        const sesiDipilihId = elemen('#jadwal-sesi', form)?.value ?? '';
        const sesiDipilih = daftarSesi.find((item) => String(item.id) === String(sesiDipilihId));
        const rentangServer = bagianRingkasan[2] ?? '';
        const waktuServer = rentangServer.match(/((?:[01]\d|2[0-3]):[0-5]\d)\s*[–-]\s*((?:[01]\d|2[0-3]):[0-5]\d)/);
        const waktuMulai = waktuServer?.[1] ?? (rentangServer === '' ? sesiDipilih?.mulai : '');
        const waktuSelesai = waktuServer?.[2] ?? (rentangServer === '' ? sesiDipilih?.selesai : '');
        const rentangWaktu = waktuServer
            ? `${waktuMulai}–${waktuSelesai}`
            : (rentangServer || (waktuMulai && waktuSelesai ? `${waktuMulai}–${waktuSelesai}` : ''));
        const durasi = durasiJamPelajaran(waktuMulai, waktuSelesai);
        if (ringkasanEl) ringkasanEl.classList.toggle('hidden', !ringkasanAktif);
        if (ringkasanAktif) {
            setTeks(elemen('[data-check-hari]', panel), bagianRingkasan[0] ?? '');
            setTeks(elemen('[data-check-sesi]', panel), bagianRingkasan[1] ?? '');
            setTeks(elemen('[data-check-jam]', panel), rentangWaktu);
            const durasiEl = elemen('[data-check-durasi]', panel);
            setTeks(durasiEl, durasi);
            if (durasiEl) durasiEl.classList.toggle('hidden', durasi === '');
        } else {
            const durasiEl = elemen('[data-check-durasi]', panel);
            setTeks(durasiEl, '');
            if (durasiEl) durasiEl.classList.add('hidden');
        }

        const daftarJenisPemeriksaan = [
            { key: 'guru', berhasil: 'Bebas' },
            { key: 'ruang', berhasil: 'Tersedia' },
            { key: 'kelas', berhasil: 'Aman' },
        ];
        let berhasil = 0;
        daftarJenisPemeriksaan.forEach((jenis, index) => {
            const hasil = pemeriksaan.find((item) => item?.key === jenis.key) ?? pemeriksaan[index];
            const kartu = elemen(`[data-check-card="${jenis.key}"]`, panel);
            const nilai = elemen(`[data-check-result="${jenis.key}"]`, panel);
            const ikon = elemen(`[data-check-mark="${jenis.key}"]`, panel);
            const statusHasil = hasil?.status ?? (!hasil
                ? 'idle'
                : (hasil.aman === true ? 'success' : (hasil.aman === false ? 'conflict' : 'idle')));
            const stateKartu = ['success', 'conflict', 'invalid', 'error'].includes(statusHasil)
                ? statusHasil
                : 'idle';
            if (hasil?.aman === true) berhasil++;
            if (kartu) kartu.dataset.checkCardState = stateKartu;
            const teksStatus = hasil?.status_label
                || (!hasil
                    ? 'Menunggu'
                    : (hasil.aman === true ? jenis.berhasil : (hasil.aman === false ? 'Bentrok' : 'Belum dipilih')));
            if (nilai) setTeks(nilai, teksStatus);
            if (ikon) {
                ikon.dataset.checkMarkState = stateKartu;
                ikon.setAttribute('aria-label', `${hasil?.label ?? jenis.key}: ${teksStatus}`);
            }
        });

        const jumlahPemeriksaan = daftarJenisPemeriksaan.length;
        const persenProgres = Math.round((berhasil / jumlahPemeriksaan) * 100);
        setTeks(elemen('[data-check-progress-label]', panel), `${berhasil} dari ${jumlahPemeriksaan} pemeriksaan berhasil`);
        setTeks(elemen('[data-check-progress-percent]', panel), `${persenProgres}%`);
        const progressbar = elemen('[data-check-progressbar]', panel);
        if (progressbar) progressbar.setAttribute('aria-valuenow', String(berhasil));
        const progress = elemen('[data-check-progress]', panel);
        if (progress) progress.style.width = `${persenProgres}%`;

        const konflikEl = elemen('[data-check-konflik]', panel);
        if (konflikEl) {
            konflikEl.replaceChildren();
            konflik.forEach((item) => {
                const kartu = buatElemen('div', 'rounded-lg border border-[#F3B7B1] bg-white/70 px-3 py-2');
                kartu.append(buatElemen('p', 'text-xs font-bold text-[#A3261C]', item.judul ?? 'Bentrok'));
                kartu.append(buatElemen('p', 'mt-0.5 text-xs text-[#7A1D16]', item.pesan ?? ''));
                if (item.jadwal) {
                    const info = buatElemen('p', 'mt-1 text-[11px] text-[#7A1D16]');
                    info.textContent = `${item.jadwal.hari} · ${item.jadwal.jam} · ${item.jadwal.guru} · ${item.jadwal.mapel} · ${item.jadwal.kelas} · Ruang ${item.jadwal.ruang}`;
                    kartu.append(info);
                }
                konflikEl.append(kartu);
            });
            konflikEl.classList.toggle('hidden', konflik.length === 0);
        }
        const rekomendasiWrap = elemen('[data-check-rekomendasi-wrap]', panel);
        const rekomendasiEl = elemen('[data-check-rekomendasi]', panel);
        if (rekomendasiEl) {
            rekomendasiEl.replaceChildren();
            rekomendasi.forEach((item) => {
                const tombol = buatElemen(
                    'button',
                    'w-full rounded-lg border border-[var(--jg-line)] bg-white px-3 py-2 text-left transition hover:bg-[var(--jg-surface-soft)]',
                );
                tombol.type = 'button';
                tombol.dataset.rekomendasi = JSON.stringify(item.nilai ?? {});
                tombol.append(buatElemen('p', 'text-xs font-bold jg-title', item.label ?? 'Rekomendasi'));
                if (item.deskripsi) tombol.append(buatElemen('p', 'mt-0.5 text-[11px] jg-muted', item.deskripsi));
                tombol.addEventListener('click', () => terapkanRekomendasi(item.nilai ?? {}));
                rekomendasiEl.append(tombol);
            });
        }
        if (rekomendasiWrap) rekomendasiWrap.classList.toggle('hidden', !Array.isArray(rekomendasi) || rekomendasi.length === 0);
        const ikonHeader = elemen('[data-check-icon-wrap]', panel);
        if (ikonHeader) ikonHeader.dataset.checkIconState = statusDiizinkan;
        const pengubahJadwal = window.saskansaChange?.get?.(form);
        if (pengubahJadwal) window.saskansaChange.valid(form, aman === true);
        if (form?.dataset.mode !== 'edit' || !pengubahJadwal) {
            daftarElemen('[data-simpan-utama], [data-simpan-lagi]', root).forEach((tombol) => {
                tombol.disabled = aman !== true;
            });
        }
    };

    const cekBentrok = () => {
        if (!form || !storeUrl) return;
        window.clearTimeout(state.cekTimer);
        const token = ++state.cekToken;
        aturCheck({
            aman: false,
            status: 'loading',
            pesan: 'Pemeriksaan guru, ruangan, dan kelas sedang berlangsung.',
            pemeriksaan: [],
            konflik: [],
            rekomendasi: [],
        });
        state.cekTimer = window.setTimeout(async () => {
            const hari = elemen('#jadwal-hari', form)?.value ?? '';
            const sesiId = elemen('#jadwal-sesi', form)?.value ?? '';
            const rombel = elemen('#jadwal-rombel', form)?.value ?? '';
            const guruId = elemen('#jadwal-guru', form)?.value ?? '';
            const roomId = elemen('#jadwal-ruang', form)?.value ?? '';
            if (!hari || !sesiId || !rombel || !guruId) {
                aturCheck({
                    aman: false,
                    status: 'idle',
                    judul: 'Menunggu data',
                    pesan: 'Pilih hari, sesi, guru, dan kelas terlebih dahulu untuk memeriksa bentrok.',
                    pemeriksaan: [
                        { key: 'guru', label: 'Guru', aman: null, status: 'idle', status_label: guruId ? 'Belum diperiksa' : 'Belum dipilih' },
                        { key: 'ruang', label: 'Ruangan', aman: null, status: 'idle', status_label: roomId ? 'Belum diperiksa' : 'Belum dipilih' },
                        { key: 'kelas', label: 'Kelas', aman: null, status: 'idle', status_label: rombel ? 'Belum diperiksa' : 'Belum dipilih' },
                    ],
                });
                return;
            }

            if (root.dataset.sudutPandang === 'guru') {
                const mapelId = String(elemen('#jadwal-mapel', form)?.value ?? '');
                const pasanganValid = !state.penugasanMemuat && state.penugasanAktif.some((item) =>
                    item.rombel === rombel && String(item.mapel_id) === mapelId);
                if (!pasanganValid) {
                    aturCheck({
                        aman: false,
                        status: 'warning',
                        judul: 'Perlu penugasan valid',
                        pesan: 'Pilih kelas dan mata pelajaran yang sesuai dengan penugasan guru untuk memeriksa bentrok.',
                        pemeriksaan: [
                            { key: 'guru', label: 'Guru', aman: null, status: 'idle', status_label: 'Belum diperiksa' },
                            { key: 'ruang', label: 'Ruangan', aman: null, status: 'idle', status_label: roomId ? 'Belum diperiksa' : 'Belum dipilih' },
                            { key: 'kelas', label: 'Kelas', aman: null, status: 'idle', status_label: 'Belum diperiksa' },
                        ],
                    });
                    return;
                }
            }

            const sesi = daftarSesi.find((item) => String(item.id) === String(sesiId));
            const data = new FormData(form);
            // Form edit membawa _method=PUT untuk submit form. Pemeriksaan ini
            // tetap POST ke endpoint intent; jangan biarkan method spoofing
            // mengubah URL /intent menjadi route PUT /{jadwal}.
            data.delete('_method');
            data.set('intent', 'cek-bentrok');
            const jadwalId = Number.parseInt(form.dataset.jadwalId || '0', 10);
            if (Number.isInteger(jadwalId) && jadwalId > 0) data.set('jadwal_id', String(jadwalId));
            else data.delete('jadwal_id');
            data.set('sesi_label', sesi ? `Sesi ${sesi.nama}` : 'Sesi —');

            try {
                const respons = await fetch(intentUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: data,
                });
                const hasil = await respons.json().catch(() => null);
                if (token !== state.cekToken) return;
                if (!respons.ok || hasil?.status !== 'success') {
                    aturCheck({
                        aman: false,
                        status: 'error',
                        judul: 'Pemeriksaan gagal',
                        pesan: pesanGalat(hasil, 'Pemeriksaan bentrok gagal. Coba lagi sebelum menyimpan.'),
                        pemeriksaan: [
                            { key: 'guru', label: 'Guru', aman: null, status: 'error', status_label: 'Gagal diperiksa' },
                            { key: 'ruang', label: 'Ruangan', aman: null, status: 'error', status_label: 'Gagal diperiksa' },
                            { key: 'kelas', label: 'Kelas', aman: null, status: 'error', status_label: 'Gagal diperiksa' },
                        ],
                    });
                    return;
                }
                const hasilCek = hasil.data ?? {};
                const pemeriksaan = Array.isArray(hasilCek.pemeriksaan) ? hasilCek.pemeriksaan : [];
                const konflik = Array.isArray(hasilCek.konflik) ? hasilCek.konflik : [];
                if (Array.isArray(hasilCek.ruangan_tersedia) && !state.ruangMemuat) {
                    terapkanDaftarRuangan(hasilCek.ruangan_tersedia, {
                        slotLengkap: Boolean(hari && sesiId),
                        targetRoomId: String(elemen('#jadwal-ruang', form)?.value || ''),
                    });
                }
                const adaKonflikAtauTidakValid = pemeriksaan.some((item) => item.aman === false) || konflik.length > 0;
                const ruanganBelumDipilih = Boolean(hasilCek.ruangan_belum_dipilih)
                    || pemeriksaan.some((item) => item?.key === 'ruang' && item?.status === 'idle');
                const semuaAman = hasilCek.aman === true && !adaKonflikAtauTidakValid;
                const status = adaKonflikAtauTidakValid
                    ? 'conflict'
                    : (!semuaAman || ruanganBelumDipilih ? 'warning' : 'success');
                const judul = status === 'success'
                    ? 'Tidak ada bentrok'
                    : (status === 'conflict'
                        ? 'Bentrok terdeteksi'
                        : (ruanganBelumDipilih && semuaAman ? 'Sebagian diperiksa' : 'Perlu perhatian'));
                aturCheck({
                    aman: semuaAman,
                    status,
                    judul,
                    pesan: hasilCek.pesan ?? 'Hasil pemeriksaan belum lengkap.',
                    ringkasan: hasilCek.ringkasan ?? '',
                    pemeriksaan,
                    konflik,
                    rekomendasi: hasilCek.rekomendasi ?? [],
                });
            } catch {
                if (token !== state.cekToken) return;
                aturCheck({
                    aman: false,
                    status: 'error',
                    judul: 'Pemeriksaan gagal',
                    pesan: 'Tidak dapat terhubung ke server untuk memeriksa bentrok. Coba lagi sebelum menyimpan.',
                    pemeriksaan: [
                        { key: 'guru', label: 'Guru', aman: null, status: 'error', status_label: 'Gagal diperiksa' },
                        { key: 'ruang', label: 'Ruangan', aman: null, status: 'error', status_label: 'Gagal diperiksa' },
                        { key: 'kelas', label: 'Kelas', aman: null, status: 'error', status_label: 'Gagal diperiksa' },
                    ],
                });
            }
        }, 250);
    };

    const daftarPenugasanTerpilih = () => {
        if (root.dataset.sudutPandang === 'guru') return state.penugasanAktif;
        const guru = elemen('#jadwal-guru', form);
        if (!guru) return [];
        try {
            const penugasan = JSON.parse(guru.selectedOptions[0]?.dataset.penugasan ?? '[]');
            return Array.isArray(penugasan) ? penugasan : [];
        } catch {
            return [];
        }
    };

    const sinkronPilihanGuru = () => {
        if (root.dataset.sudutPandang === 'guru') return;
        const guru = elemen('#jadwal-guru', form);
        const rombel = elemen('#jadwal-rombel', form)?.value ?? '';
        const mapelId = String(elemen('#jadwal-mapel', form)?.value ?? '');
        if (!guru) return;

        [...guru.options].forEach((option) => {
            if (!option.value || !rombel) {
                option.hidden = false;
                option.disabled = false;
                return;
            }
            let pairs = [];
            try { pairs = JSON.parse(option.dataset.penugasan ?? '[]'); } catch { pairs = []; }
            const cocok = pairs.some((item) => String(item.rombel ?? '') === rombel
                && (!mapelId || String(item.mapel_id ?? '') === mapelId));
            option.hidden = !cocok;
            option.disabled = !cocok;
        });

        if (guru.selectedOptions[0]?.disabled) guru.value = '';
    };

    const sinkronMapel = ({ prefill = false, mapelNamaTersimpan = '' } = {}) => {
        const rombel = elemen('#jadwal-rombel', form);
        const guru = elemen('#jadwal-guru', form);
        const mapelInput = elemen('#jadwal-mapel', form);
        const mapelTampil = elemen('#jadwal-mapel-tampil', form);
        const mapelPilih = elemen('#jadwal-mapel-pilih', form);
        const pemuat = elemen('[data-mapel-loading]', form);
        const pesanKosong = elemen('[data-mapel-kosong]', form);
        const rombelId = rombel?.value ?? '';
        const guruId = guru?.value ?? '';
        const mapelSekarang = String(mapelInput?.value ?? '');
        const namaTersimpan = String(mapelTampil?.value || mapelNamaTersimpan || '');
        mapelTampil?.classList.remove('hidden');
        mapelPilih?.classList.add('hidden');
        const mapelTersimpan = prefill && mapelSekarang !== ''
            ? { id: mapelSekarang, nama: namaTersimpan !== '' ? namaTersimpan : 'Mata Pelajaran' }
            : null;

        if (!prefill) {
            if (mapelInput) mapelInput.value = '';
            if (mapelTampil) mapelTampil.value = 'Belum ada penugasan';
        }
        if (pemuat) pemuat.classList.remove('hidden');
        if (pesanKosong) pesanKosong.classList.add('hidden');

        if (guruId) {
            const penugasanGuru = daftarPenugasanTerpilih()
                .filter((item) => item && String(item.mapel_id ?? '') !== '');
            const penugasanRombel = rombelId
                ? penugasanGuru.filter((item) => String(item.rombel ?? '') === rombelId)
                : penugasanGuru;
            const daftarMapel = new Map();
            penugasanRombel.forEach((item) => {
                const id = String(item.mapel_id);
                if (!daftarMapel.has(id)) daftarMapel.set(id, String(item.mapel ?? 'Mata Pelajaran'));
            });

            let cocok = null;
            if (mapelSekarang && daftarMapel.has(mapelSekarang)) {
                cocok = { id: mapelSekarang, nama: daftarMapel.get(mapelSekarang) };
            } else if (rombelId && daftarMapel.size === 1) {
                const [id, nama] = daftarMapel.entries().next().value;
                cocok = { id, nama };
            } else if (root.dataset.sudutPandang !== 'guru' && mapelTersimpan && daftarMapel.has(String(mapelTersimpan.id))) {
                cocok = mapelTersimpan;
            }

            if (mapelInput) mapelInput.value = cocok?.id ?? '';
            if (mapelPilih) {
                const banyakPilihan = Boolean(rombelId && daftarMapel.size > 1);
                mapelPilih.replaceChildren(new Option('Pilih mata pelajaran', ''));
                daftarMapel.forEach((nama, id) => mapelPilih.add(new Option(nama, id)));
                mapelPilih.value = banyakPilihan ? (cocok?.id ?? '') : '';
                mapelPilih.classList.toggle('hidden', !banyakPilihan);
            }
            mapelTampil?.classList.toggle('hidden', Boolean(rombelId && daftarMapel.size > 1));
            if (mapelTampil) {
                mapelTampil.value = cocok?.nama
                    ?? (root.dataset.sudutPandang !== 'guru' && prefill && mapelSekarang !== '' ? (namaTersimpan || 'Mata Pelajaran') : (rombelId ? 'Belum ada penugasan' : 'Pilih kelas terlebih dahulu'));
            }

            if (pesanKosong && !cocok) {
                if (rombelId) {
                    pesanKosong.textContent = daftarMapel.size > 1
                        ? 'Ada beberapa mata pelajaran yang ditugaskan pada kelas ini. Periksa penugasan guru sebelum membuat jadwal.'
                        : 'Penugasan guru belum sesuai. Guru ini belum memiliki penugasan mengajar mata pelajaran pada kelas/rombel ini. Periksa menu Data Guru.';
                } else if (penugasanGuru.length > 1) {
                    pesanKosong.textContent = 'Guru memiliki lebih dari satu penugasan. Pilih kelas / rombel terlebih dahulu.';
                } else {
                    pesanKosong.textContent = 'Penugasan guru belum sesuai. Guru ini belum memiliki penugasan mengajar mata pelajaran. Periksa menu Data Guru.';
                }
                pesanKosong.classList.remove('hidden');
            }
        } else if (root.dataset.sudutPandang !== 'guru' && mapelTersimpan) {
            if (mapelInput) mapelInput.value = mapelTersimpan.id;
            if (mapelTampil) mapelTampil.value = mapelTersimpan.nama;
        } else if (pesanKosong) {
            pesanKosong.textContent = 'Pilih guru pengampu terlebih dahulu.';
            pesanKosong.classList.remove('hidden');
        }

        if (pemuat) pemuat.classList.add('hidden');
        window.saskansaChange?.refresh?.(form);
        window.saskansaKelasSelector?.refresh?.(form);
        sinkronPilihanGuru();
        cekBentrok();
    };

    const muatPenugasanGuru = async ({ prefill = false } = {}) => {
        const guru = elemen('#jadwal-guru', form);
        const rombel = elemen('#jadwal-rombel', form);
        const mapelInput = elemen('#jadwal-mapel', form);
        const mapelTampil = elemen('#jadwal-mapel-tampil', form);
        const pemuat = elemen('[data-mapel-loading]', form);
        const pesanKelas = elemen('[data-kelas-kosong]', form);
        if (!guru || !rombel) return;

        const token = ++state.penugasanToken;
        const guruId = guru.value;
        const pilihanLama = prefill ? rombel.value : '';
        const mapelLama = prefill ? String(mapelInput?.value ?? '') : '';
        state.penugasanMemuat = true;
        state.penugasanAktif = [];
        rombel.disabled = true;
        if (pemuat) pemuat.classList.remove('hidden');
        if (pesanKelas) {
            pesanKelas.textContent = 'Memuat kelas dari penugasan guru…';
            pesanKelas.classList.remove('hidden');
        }
        if (!prefill) rombel.value = '';
        if (mapelInput) mapelInput.value = '';
        if (mapelTampil) mapelTampil.value = guruId ? 'Memuat penugasan…' : 'Pilih guru terlebih dahulu';
        daftarElemen('#jadwal-rombel option[value]', form).forEach((option) => {
            if (option.value !== '') { option.hidden = true; option.disabled = true; }
        });
        window.saskansaKelasSelector?.refresh?.(form);

        if (!guruId) {
            state.penugasanMemuat = false;
            rombel.disabled = true;
            if (pemuat) pemuat.classList.add('hidden');
            if (pesanKelas) {
                pesanKelas.textContent = 'Pilih guru untuk memuat kelas penugasannya.';
                pesanKelas.classList.remove('hidden');
            }
            sinkronMapel();
            return;
        }

        const urlDariOpsi = guru.selectedOptions[0]?.dataset.penugasanUrl;
        const templateUrl = root.dataset.penugasanUrlTemplate;
        const url = urlDariOpsi || (templateUrl && guruId
            ? templateUrl.replace('__ID__', encodeURIComponent(guruId))
            : '');
        try {
            if (!url) throw new Error('URL penugasan guru tidak tersedia pada konfigurasi halaman maupun opsi guru.');
            const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) throw new Error(`Gagal memuat penugasan (${response.status}).`);
            const payload = await response.json();
            if (token !== state.penugasanToken || guru.value !== guruId) return;

            const data = payload?.data ?? {};
            const mapelNama = new Map((Array.isArray(data.mapel) ? data.mapel : []).map((item) => [String(item.id), String(item.nama ?? 'Mata Pelajaran')]));
            const kelasOptionById = new Map(daftarElemen('#jadwal-rombel option[data-kelas-id]', form).map((option) => [String(option.dataset.kelasId), option]));
            const pasangan = [];
            (Array.isArray(data.penugasan) ? data.penugasan : []).forEach((item) => {
                const mapelId = String(item.mata_pelajaran_id ?? '');
                (Array.isArray(item.kelas_ids) ? item.kelas_ids : []).forEach((kelasId) => {
                    const option = kelasOptionById.get(String(kelasId));
                    if (option && mapelId) pasangan.push({ rombel: option.value, mapel_id: mapelId, mapel: mapelNama.get(mapelId) ?? 'Mata Pelajaran' });
                });
            });
            state.penugasanAktif = pasangan;
            const rombelDiampu = new Set(pasangan.map((item) => item.rombel));
            daftarElemen('#jadwal-rombel option[value]', form).forEach((option) => {
                if (option.value === '') return;
                option.hidden = !rombelDiampu.has(option.value);
                option.disabled = option.hidden;
            });
            rombel.disabled = rombelDiampu.size === 0;
            if (pilihanLama && rombelDiampu.has(pilihanLama)) rombel.value = pilihanLama;
            else rombel.value = '';
            const pasanganLama = pasangan.find((item) => item.rombel === rombel.value && String(item.mapel_id) === mapelLama);
            if (pasanganLama && mapelInput) mapelInput.value = pasanganLama.mapel_id;
            if (pesanKelas) {
                pesanKelas.textContent = rombelDiampu.size
                    ? `${rombelDiampu.size} kelas tersedia sesuai penugasan guru.`
                    : 'Guru ini belum memiliki penugasan kelas. Atur melalui Data Guru → Penugasan Mengajar.';
                pesanKelas.classList.toggle('hidden', rombelDiampu.size > 0);
            }
        } catch (error) {
            if (token !== state.penugasanToken) return;
            state.penugasanAktif = [];
            rombel.value = '';
            rombel.disabled = true;
            if (pesanKelas) {
                pesanKelas.textContent = 'Penugasan guru gagal dimuat. Periksa koneksi lalu pilih guru kembali.';
                pesanKelas.classList.remove('hidden');
            }
            console.error('Gagal memuat penugasan guru untuk jadwal:', error);
        } finally {
            if (token === state.penugasanToken) {
                state.penugasanMemuat = false;
                if (pemuat) pemuat.classList.add('hidden');
                window.saskansaKelasSelector?.refresh?.(form);
                sinkronMapel({ prefill, mapelNamaTersimpan: mapelTampil?.value ?? '' });
            }
        }
    };

    const sinkronGuru = ({ prefill = false } = {}) => {
        const guru = elemen('#jadwal-guru', form);
        if (!guru) return;

        const rombel = elemen('#jadwal-rombel', form);
        if (root.dataset.sudutPandang === 'guru') {
            muatPenugasanGuru({ prefill });
            return;
        } else {
            daftarElemen('#jadwal-rombel option[data-guru]', form).forEach((opsi) => {
                opsi.hidden = opsi.dataset.guru !== '' && opsi.dataset.guru !== guru.value;
                opsi.disabled = opsi.hidden;
            });
        }

        if (!prefill && rombel && rombel.selectedOptions[0]?.hidden) {
            rombel.value = '';
        }

        sinkronMapel({
            prefill,
            mapelNamaTersimpan: elemen('#jadwal-mapel-tampil', form)?.value ?? '',
        });
        window.saskansaChange?.refresh?.(form);
        window.saskansaKelasSelector?.refresh?.(form);
    };

    const bukaForm = (mode, data = {}) => {
        if (!form) return;
        const id = String(data.id ?? '');
        const edit = mode === 'edit' && id !== '';
        form.dataset.mode = edit ? 'edit' : 'tambah';
        form.dataset.jadwalId = id;
        form.action = edit ? updateTemplate.replace('__ID__', id) : storeUrl;

        let metode = elemen('input[name="_method"]', form);
        if (edit && !metode) {
            metode = document.createElement('input');
            metode.type = 'hidden';
            metode.name = '_method';
            form.append(metode);
        }
        if (edit) {
            metode.value = 'PUT';
        } else if (metode) {
            metode.remove();
        }

        const item = semuaItems.find((siswa) => String(siswa.id) === id);
        const bukaDariOld = root.dataset.bukaModal === '1' && root.dataset.errorsAny === '1';
        const guruId = data.guruId ?? (bukaDariOld ? root.dataset.oldGuruId : '') ?? item?.guru_id ?? root.dataset.guruAwalId ?? '';
        const hari = data.hari ?? item?.hari ?? state.hariFokus ?? hariAktif[0] ?? '';
        const rombel = data.rombel ?? (bukaDariOld ? root.dataset.oldRombel : '') ?? (item ? `${item.kelas}|${item.jurusan}` : '');
        const roomId = data.roomId ?? item?.room_id ?? '';
        const sesiId = data.sesiId ?? item?.sesi_id ?? '';
        const mapelId = data.mapel ?? (bukaDariOld ? root.dataset.oldMapelId : '') ?? item?.mapel_id ?? root.dataset.mapelAwalId ?? '';
        const mapelNama = data.mapelNama ?? item?.mapel ?? root.dataset.mapelAwalNama ?? 'Mata Pelajaran';

        const inputGuru = elemen('#jadwal-guru', form);
        if (inputGuru) inputGuru.value = String(guruId);
        elemen('#jadwal-hari', form).value = hari;
        elemen('#jadwal-rombel', form).value = rombel;
        state.roomIdPilihan = roomId === null || roomId === undefined ? '' : String(roomId);
        const selectRuang = elemen('#jadwal-ruang', form);
        if (selectRuang) selectRuang.value = [...selectRuang.options].some((o) => o.value === state.roomIdPilihan) ? state.roomIdPilihan : '';
        elemen('#jadwal-sesi', form).value = sesiId === null ? '' : String(sesiId);
        elemen('#jadwal-mapel', form).value = String(mapelId);
        elemen('#jadwal-mapel-tampil', form).value = String(mapelNama);
        form.dataset.jamLama = data.jamLama ?? item?.tersimpan ?? '';

        setTeks(elemen('#jadwal-modal-title', overlayForm), edit ? 'Ubah jadwal mengajar' : 'Tambah jadwal mengajar');
        setTeks(elemen('[data-label-simpan]', root), edit ? 'Simpan perubahan' : 'Simpan jadwal');
        aturHariTerpilih();
        sinkronGuru({ prefill: edit });
        aturSesiTerisi();
        if (edit && window.saskansaChange?.bind) {
            const perubahanJadwal = window.saskansaChange.bind(form, {
                save: '[data-simpan-utama], [data-simpan-lagi]',
                sources: () => ({
                    hari: elemen('#jadwal-hari', form)?.value ?? '',
                    sesi_id: elemen('#jadwal-sesi', form)?.value ?? '',
                    rombel: elemen('#jadwal-rombel', form)?.value ?? '',
                    mata_pelajaran_id: elemen('#jadwal-mapel', form)?.value ?? '',
                    guru_id: elemen('#jadwal-guru', form)?.value ?? '',
                    room_id: elemen('#jadwal-ruang', form)?.value ?? '',
                }),
                always: false,
            });
            perubahanJadwal?.always?.(false);
            perubahanJadwal?.busy?.(false);
            perubahanJadwal?.snapshot?.();
        } else {
            window.saskansaChange?.always?.(form, true);
            window.saskansaChange?.busy?.(form, false);
        }
        aturCheck({
            aman: false,
            judul: 'Pemeriksaan bentrok',
            pesan: 'Pilih hari, sesi, guru, kelas, dan ruangan untuk memeriksa bentrok secara langsung.',
        });
        bukaOverlay(overlayForm);
        muatRuanganTersedia().finally(() => cekBentrok());
    };

    const hitungPerubahan = () => {
        const saranTerpilih = daftarElemen('[data-saran-check]:checked', root).length;
        const bentrokTerpilih = daftarElemen('[data-bentrok-pilih]', root).filter((select) => select.value !== '').length;
        const jumlah = saranTerpilih + bentrokTerpilih;
        setTeks(elemen('[data-jumlah-perubahan]', root), jumlah);
        setTeks(elemen('[data-terapkan-label]', root), `Terapkan ${jumlah} perubahan`);
        const tombol = elemen('[data-terapkan]', root);
        if (tombol) tombol.disabled = jumlah === 0;
    };

    const bukaPenyesuaian = (fokus = '') => {
        if (fokus !== '') {
            const target = daftarElemen('[data-bentrok-grup]', root).find((el) => el.dataset.bentrokGrup === fokus);
            target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        hitungPerubahan();
        bukaOverlay(overlayPenyesuaian);
    };

    const kirimIntent = async (body, pesanBawaan) => {
        body.set('_token', csrf);
        const respons = await fetch(intentUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf,
            },
            body,
        });
        const hasil = await respons.json().catch(() => null);
        if (!respons.ok || hasil?.status !== 'success') {
            throw new Error(pesanGalat(hasil, pesanBawaan));
        }
        return hasil;
    };

    const publikasikanJadwal = async (jadwalId = 0) => {
        if (!intentUrl) return;

        const data = new FormData();
        data.set('intent', jadwalId > 0 ? 'publikasikan' : 'publikasikan-semua');
        data.set('tahun_ajaran', root.dataset.tahunAjaran ?? '');
        data.set('semester', root.dataset.semester ?? '');
        if (root.dataset.rombel) data.set('rombel', root.dataset.rombel);
        if (jadwalId > 0) data.set('jadwal_id', String(jadwalId));

        try {
            window.saskansaLoading?.show?.('Memublikasikan jadwal...');
            await kirimIntent(data, 'Publikasi jadwal gagal.');
            window.location.reload();
        } catch (error) {
            notifikasi(pesanGalat(error, 'Publikasi jadwal gagal.'), false);
        } finally {
            window.saskansaLoading?.hide?.();
        }
    };

    const selesaiPerubahan = (pesan) => {
        tutupOverlay(overlayPenyesuaian);
        notifikasi(pesan);
        window.setTimeout(() => window.location.reload(), 800);
    };

    const overlayBentrok = elemen('[data-bentrok-overlay]', root);
    const stateBentrok = {
        jadwalId: 0,
        detail: null,
        pilihId: 0,
        sesiId: 0,
        hari: '',
        pratinjau: null,
        token: 0,
        tokenPratinjau: 0,
        menyimpan: false,
    };

    const paramBentrok = (intent, tambahan = {}) => {
        const data = new URLSearchParams({
            intent,
            tahun_ajaran: root.dataset.tahunAjaran ?? '',
            semester: root.dataset.semester ?? '',
            ...tambahan,
        });
        return data;
    };

    const tutupBentrok = () => {
        stateBentrok.detail = null;
        stateBentrok.pratinjau = null;
        stateBentrok.pilihId = 0;
        stateBentrok.sesiId = 0;
        stateBentrok.hari = '';
        stateBentrok.token++;
        stateBentrok.tokenPratinjau++;
        tutupOverlay(overlayBentrok);
    };

    const aturTampilanBentrok = (bagian) => {
        const peta = {
            muat: '[data-bentrok-muat]',
            gagal: '[data-bentrok-gagal]',
            konten: '[data-bentrok-konten]',
        };
        Object.entries(peta).forEach(([kunci, selector]) => {
            const el = elemen(selector, overlayBentrok);
            if (el) el.hidden = kunci !== bagian;
        });
    };

    const jadwalBentrokTerpilih = () => (stateBentrok.detail?.alternatif ?? [])
        .find((item) => Number(item.id) === Number(stateBentrok.pilihId)) ?? null;

    const infoJadwalBentrok = (jadwal) => [
        `${jadwal.kelas ?? '-'} · ${jadwal.mapel ?? '-'}`,
        `${jadwal.guru ?? '-'} · Ruang ${jadwal.ruang ?? '-'}`,
        `${jadwal.hari ?? '-'} · ${jadwal.sesi_label ?? '-'} · ${jadwal.jam ?? '-'}`,
    ].filter(Boolean);

    const kartuJadwalBentrok = (jadwal, kelas = '') => {
        const kartu = buatElemen('div', `rounded-lg border border-[var(--jg-line)] bg-[var(--surface)] px-2.5 py-2 ${kelas}`);
        infoJadwalBentrok(jadwal).forEach((baris, indeks) => {
            kartu.append(buatElemen(
                'p',
                indeks === 0 ? 'text-xs font-bold jg-title' : 'mt-0.5 text-[11px] jg-muted',
                baris,
            ));
        });
        return kartu;
    };

    const renderInfoBentrok = () => {
        const grup = stateBentrok.detail?.grup ?? {};
        setTeks(elemen('[data-bentrok-hari]', overlayBentrok), grup.hari ?? '-');
        setTeks(elemen('[data-bentrok-sesi]', overlayBentrok), grup.sesi_label ?? '-');
        setTeks(elemen('[data-bentrok-jam]', overlayBentrok), grup.jam ?? '-');
        setTeks(
            elemen('[data-bentrok-jenis]', overlayBentrok),
            (grup.jenis_label ?? 'Bentrok').replaceAll(' · ', ' / ')
        );

        const daftarKonflik = elemen('[data-bentrok-konflik]', overlayBentrok);
        const daftarJadwal = elemen('[data-bentrok-daftar]', overlayBentrok);
        if (!daftarKonflik || !daftarJadwal) return;
        daftarKonflik.replaceChildren();
        daftarJadwal.replaceChildren();

        (grup.konflik ?? []).forEach((konflik) => {
            const kartu = buatElemen('div', 'rounded-lg bg-[var(--surface)] px-2.5 py-2');
            kartu.append(buatElemen('p', 'text-[11px] font-bold text-[#A3261C]', konflik.judul ?? 'Bentrok'));
            kartu.append(buatElemen('p', 'mt-0.5 text-[11px] leading-relaxed', konflik.pesan ?? ''));
            daftarKonflik.append(kartu);
        });

        (stateBentrok.detail?.alternatif ?? []).forEach((jadwal) => {
            daftarJadwal.append(kartuJadwalBentrok(jadwal));
        });
    };

    const renderPilihJadwal = () => {
        const wadah = elemen('[data-bentrok-pilih-jadwal]', overlayBentrok);
        if (!wadah) return;
        wadah.replaceChildren();
        const daftar = stateBentrok.detail?.alternatif ?? [];
        setTeks(elemen('[data-bentrok-jumlah-jadwal]', overlayBentrok), `${daftar.length} jadwal terlibat`);

        daftar.forEach((jadwal) => {
            const aktif = Number(jadwal.id) === Number(stateBentrok.pilihId);
            const tombol = buatElemen(
                'button',
                `jg-session-pilih w-full ${aktif ? 'border-[#1A6BDB]!' : ''}`,
            );
            tombol.type = 'button';
            tombol.setAttribute('aria-pressed', aktif ? 'true' : 'false');
            tombol.dataset.bentrokPilih = String(jadwal.id);
            infoJadwalBentrok(jadwal).forEach((baris, indeks) => {
                tombol.append(buatElemen(
                    'p',
                    indeks === 0 ? 'text-xs font-bold jg-title' : 'mt-0.5 text-[11px] jg-muted',
                    baris,
                ));
            });
            tombol.append(buatElemen(
                'p',
                'mt-1 text-[11px] font-bold text-[#0F6B3C]',
                aktif ? '✓ Jadwal ini akan dipindahkan' : 'Klik untuk memindahkan jadwal ini',
            ));
            tombol.addEventListener('click', () => {
                stateBentrok.pilihId = Number(jadwal.id);
                stateBentrok.sesiId = 0;
                stateBentrok.hari = '';
                stateBentrok.pratinjau = null;
                stateBentrok.tokenPratinjau++;
                const simpan = elemen('[data-bentrok-simpan]', overlayBentrok);
                if (simpan) simpan.disabled = true;
                setTeks(
                    elemen('[data-bentrok-ringkasan]', overlayBentrok),
                    'Pilih hari dan sesi pengganti untuk melanjutkan.'
                );
                const pratinjauWrap = elemen('[data-bentrok-pratinjau-wrap]', overlayBentrok);
                if (pratinjauWrap) pratinjauWrap.hidden = true;
                renderPilihJadwal();
                renderAlternatif();
            });
            wadah.append(tombol);
        });
    };

    const renderAlternatif = () => {
        const wadah = elemen('[data-bentrok-alternatif]', overlayBentrok);
        const kosong = elemen('[data-bentrok-kosong]', overlayBentrok);
        if (!wadah || !kosong) return;
        wadah.replaceChildren();
        const jadwal = jadwalBentrokTerpilih();
        const daftar = jadwal?.opsi ?? [];
        kosong.hidden = daftar.length > 0;

        daftar.forEach((opsi) => {
            const aktif = opsi.hari === stateBentrok.hari && Number(opsi.sesi_id) === Number(stateBentrok.sesiId);
            const tombol = buatElemen(
                'button',
                `jg-session-pilih ${aktif ? 'border-[#0F6B3C]!' : ''}`,
            );
            tombol.type = 'button';
            tombol.setAttribute('aria-pressed', aktif ? 'true' : 'false');
            tombol.append(buatElemen('p', 'text-xs font-bold jg-title', `${opsi.hari} · ${opsi.sesi_label}`));
            tombol.append(buatElemen('p', 'mt-0.5 text-[11px] tabular-nums jg-muted', opsi.jam));
            tombol.append(buatElemen('p', 'mt-0.5 text-[11px] jg-muted', `Ruang ${opsi.ruang}`));
            tombol.append(buatElemen(
                'p',
                'mt-1 text-[11px] font-bold text-[#0F6B3C]',
                `✓ ${opsi.status_label ?? 'Tersedia'}`,
            ));
            tombol.addEventListener('click', () => {
                stateBentrok.hari = opsi.hari;
                stateBentrok.sesiId = Number(opsi.sesi_id);
                stateBentrok.pratinjau = null;
                renderAlternatif();
                muatPratinjauBentrok();
            });
            wadah.append(tombol);
        });
    };

    const renderPratinjau = () => {
        const wadah = elemen('[data-bentrok-pratinjau]', overlayBentrok);
        const pemeriksaan = elemen('[data-bentrok-pemeriksaan]', overlayBentrok);
        const bungkus = elemen('[data-bentrok-pratinjau-wrap]', overlayBentrok);
        if (!wadah || !pemeriksaan || !bungkus) return;
        wadah.replaceChildren();
        pemeriksaan.replaceChildren();
        const data = stateBentrok.pratinjau;
        bungkus.hidden = data === null;

        if (data === null) return;
        const grid = buatElemen('div', 'grid grid-cols-1 gap-2 sm:grid-cols-2');
        const sebelum = buatElemen('div', 'rounded-lg border border-[#F3B7B1] px-2.5 py-2');
        sebelum.append(buatElemen('p', 'text-[11px] font-bold text-[#A3261C]', 'Jadwal sebelumnya'));
        infoJadwalBentrok(data.sebelum).forEach((baris) => {
            sebelum.append(buatElemen('p', 'mt-0.5 text-[11px] jg-muted', baris));
        });
        const sesudah = buatElemen('div', 'rounded-lg border border-[#B7E4C7] px-2.5 py-2');
        sesudah.append(buatElemen('p', 'text-[11px] font-bold text-[#0F6B3C]', 'Jadwal setelah dipindahkan'));
        infoJadwalBentrok(data.sesudah).forEach((baris) => {
            sesudah.append(buatElemen('p', 'mt-0.5 text-[11px] jg-muted', baris));
        });
        grid.append(sebelum, sesudah);
        wadah.append(grid);

        (data.pemeriksaan ?? []).forEach((item) => {
            const baris = buatElemen('li', 'flex items-center gap-1.5 text-[11px] font-semibold');
            baris.style.color = item.aman ? '#0F6B3C' : '#A3261C';
            baris.append(buatElemen('span', '', item.aman ? '✓' : '×'), buatElemen('span', '', item.label));
            pemeriksaan.append(baris);
        });
        setTeks(elemen('[data-bentrok-ringkasan]', overlayBentrok), data.pesan ?? '');
    };

    const muatPratinjauBentrok = async () => {
        const token = ++stateBentrok.tokenPratinjau;
        const simpan = elemen('[data-bentrok-simpan]', overlayBentrok);
        if (simpan) simpan.disabled = true;
        setTeks(elemen('[data-bentrok-progres]', overlayBentrok), 'Memvalidasi guru, kelas, dan ruangan pada jadwal pengganti...');
        try {
            const hasil = await kirimIntent(paramBentrok('pratinjau-bentrok', {
                jadwal_id: String(stateBentrok.pilihId),
                hari: stateBentrok.hari,
                sesi_id: String(stateBentrok.sesiId),
            }), 'Pratinjau jadwal gagal dimuat.');
            if (token !== stateBentrok.tokenPratinjau) return;
            stateBentrok.pratinjau = hasil.data;
            renderPratinjau();
            if (simpan) simpan.disabled = !hasil.data.aman;
            if (!hasil.data.aman) notifikasi(hasil.data.pesan ?? 'Jadwal pengganti tidak tersedia.', false);
        } catch (galat) {
            if (token !== stateBentrok.tokenPratinjau) return;
            stateBentrok.pratinjau = null;
            renderPratinjau();
            notifikasi(galat.message ?? 'Pratinjau jadwal gagal dimuat.', false);
        } finally {
            if (token === stateBentrok.tokenPratinjau) {
                setTeks(
                    elemen('[data-bentrok-progres]', overlayBentrok),
                    'Identifikasi bentrok → Detail konflik → Pilih jadwal → Pilih waktu → Pratinjau → Simpan'
                );
            }
        }
    };

    const muatDetailBentrok = async () => {
        const token = ++stateBentrok.token;
        aturTampilanBentrok('muat');
        const simpan = elemen('[data-bentrok-simpan]', overlayBentrok);
        if (simpan) simpan.disabled = true;
        try {
            const hasil = await kirimIntent(paramBentrok('detail-bentrok', {
                jadwal_id: String(stateBentrok.jadwalId),
            }), 'Detail bentrok gagal dimuat.');
            if (token !== stateBentrok.token) return;
            stateBentrok.detail = hasil.data;
            stateBentrok.pilihId = Number(hasil.data.alternatif?.[0]?.id ?? 0);
            stateBentrok.sesiId = 0;
            stateBentrok.hari = '';
            stateBentrok.pratinjau = null;
            renderInfoBentrok();
            renderPilihJadwal();
            renderAlternatif();
            renderPratinjau();
            aturTampilanBentrok('konten');
            setTeks(elemen('[data-bentrok-ringkasan]', overlayBentrok), 'Pilih jadwal dan waktu pengganti untuk melanjutkan.');
        } catch (galat) {
            if (token !== stateBentrok.token) return;
            setTeks(elemen('[data-bentrok-gagal-pesan]', overlayBentrok), galat.message ?? 'Detail konflik tidak dapat dimuat.');
            aturTampilanBentrok('gagal');
        }
    };

    const bukaBentrok = (jadwalId) => {
        const id = Number(jadwalId || 0);
        if (id <= 0 || !overlayBentrok) return;
        stateBentrok.jadwalId = id;
        stateBentrok.detail = null;
        stateBentrok.pratinjau = null;
        stateBentrok.pilihId = 0;
        stateBentrok.sesiId = 0;
        stateBentrok.hari = '';
        stateBentrok.token++;
        stateBentrok.tokenPratinjau++;
        aturTampilanBentrok('muat');
        bukaOverlay(overlayBentrok);
        muatDetailBentrok();
    };

    const simpanBentrok = async () => {
        if (stateBentrok.menyimpan || stateBentrok.pratinjau === null || !stateBentrok.pratinjau.aman) return;
        stateBentrok.menyimpan = true;
        const tombol = elemen('[data-bentrok-simpan]', overlayBentrok);
        const label = elemen('[data-bentrok-simpan-label]', overlayBentrok);
        const teksAwal = label?.textContent ?? 'Simpan Perubahan';
        if (tombol) tombol.disabled = true;
        if (label) label.textContent = 'Menyimpan...';
        try {
            const hasil = await kirimIntent(paramBentrok('pindahkan-bentrok', {
                jadwal_id: String(stateBentrok.pilihId),
                hari: stateBentrok.hari,
                sesi_id: String(stateBentrok.sesiId),
            }), 'Perubahan jadwal gagal disimpan.');
            notifikasi(hasil.message ?? 'Jadwal berhasil dipindahkan.');
            tutupBentrok();
            window.setTimeout(() => window.location.reload(), 600);
        } catch (galat) {
            notifikasi(galat.message ?? 'Perubahan jadwal gagal disimpan.', false);
            if (tombol) tombol.disabled = false;
        } finally {
            stateBentrok.menyimpan = false;
            if (label) label.textContent = teksAwal;
        }
    };

    const namaBerkasEkspor = (disposisi) => {
        const utf8 = /filename\*=UTF-8''([^;]+)/i.exec(disposisi ?? '');
        if (utf8) {
            try {
                return decodeURIComponent(utf8[1]);
            } catch {
                return utf8[1];
            }
        }

        return /filename="?([^";]+)"?/i.exec(disposisi ?? '')?.[1]
            ?? `jadwal-mengajar-${root.dataset.todayIso}.xlsx`;
    };

    const unduhBlobEkspor = (blob, nama) => {
        const url = URL.createObjectURL(blob);
        const tautan = document.createElement('a');
        tautan.href = url;
        tautan.download = nama;
        document.body.append(tautan);
        tautan.click();
        tautan.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    };

    const gagalEkspor = (pesan) => {
        if (window.Swal) {
            window.Swal.fire({ icon: 'error', title: 'Gagal Mengunduh', text: pesan });
            return;
        }
        window.alert(`Gagal Mengunduh: ${pesan}`);
    };

    const tombolEkspor = elemen('[data-ekspor]', root);
    const labelEkspor = elemen('[data-ekspor-label]', tombolEkspor ?? root);
    const labelEksporAwal = labelEkspor?.textContent.trim() || 'Export Excel';
    let stateEkspor = 'idle';
    let timerEkspor = null;

    const perbaruiUrlCari = (nilai) => {
        const url = new URL(window.location.href);
        if (nilai === '') url.searchParams.delete('cari');
        else url.searchParams.set('cari', nilai.trim());
        window.history.replaceState({}, '', url.toString());

        if (!tombolEkspor?.dataset.exportUrl) return;
        const urlEkspor = new URL(tombolEkspor.dataset.exportUrl, window.location.origin);
        if (nilai === '') urlEkspor.searchParams.delete('cari');
        else urlEkspor.searchParams.set('cari', nilai.trim());
        tombolEkspor.dataset.exportUrl = urlEkspor.toString();
    };

    const terapkanCari = (nilai, sumber) => {
        if (!adminSearch) return;
        const mentah = String(nilai ?? '');
        state.cari = normalTeks(mentah);
        daftarElemen('[data-cari]', root).forEach((input) => {
            if (input !== sumber && input.value !== mentah) input.value = mentah;
        });
        perbaruiUrlCari(mentah);
        sinkronkanRingkasan();
        terapkanTampilan();
        terapkanPekan();
        terapkanHari();
        terapkanFilterGrid();
        terapkanFilterDaftar();
        terapkanCariItemLive();
        perbaruiJam();
        perbaruiEmptyCari();
    };

    const aturEkspor = (state, teks) => {
        window.clearTimeout(timerEkspor);
        stateEkspor = state;
        if (!tombolEkspor) return;
        tombolEkspor.dataset.state = state;
        tombolEkspor.disabled = state === 'muat';
        if (labelEkspor && teks) labelEkspor.textContent = teks;
    };

    const jalankanEkspor = async () => {
        if (stateEkspor === 'muat') return;
        aturEkspor('muat', 'Menyiapkan…');

        try {
            const respons = await fetch(tombolEkspor?.dataset.exportUrl ?? '', {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const tipe = respons.headers.get('Content-Type') ?? '';

            if (!respons.ok || !tipe.includes('spreadsheet')) {
                throw new Error(
                    respons.status === 403
                        ? 'Anda tidak punya akses untuk mengunduh data ini.'
                        : 'Sesi Anda sudah habis. Muat ulang halaman lalu coba lagi.'
                );
            }

            unduhBlobEkspor(await respons.blob(), namaBerkasEkspor(respons.headers.get('Content-Disposition')));
            const total = Number(respons.headers.get('X-Total-Jadwal') || 0);
            aturEkspor('sukses', total > 0 ? `${total} jadwal diunduh` : 'Tidak ada jadwal');
            timerEkspor = window.setTimeout(() => aturEkspor('idle', labelEksporAwal), 2400);
        } catch (galat) {
            aturEkspor('idle', labelEksporAwal);
            gagalEkspor(galat?.message || 'Tidak dapat terhubung ke server. Silakan coba lagi.');
        }
    };

    daftarElemen('[data-view-pilih]', root).forEach((tombol) => {
        tombol.addEventListener('click', () => {
            const mode = tombol.dataset.viewPilih;
            if (!['minggu', 'hari', 'daftar'].includes(mode) || state.view === mode) return;
            state.view = mode;
            terapkanTampilan();
            simpanTampilan();
            jadwalkanGulirTampilan(mode);
        });
    });

    daftarElemen('[data-day-tab], [data-mobile-day]', root).forEach((tombol) => {
        tombol.addEventListener('click', () => {
            const hari = tombol.dataset.dayTab ?? tombol.dataset.mobileDay;
            if (!hariAktif.includes(hari)) return;
            state.hariFokus = hari;
            state.hariUrl = hari;
            state.weekOffset = 0;
            terapkanPekan();
            terapkanHari(true);
            simpanTampilan();
        });
    });

    daftarElemen('[data-filter-kelas], [data-filter-status]', root).forEach((select) => {
        select.addEventListener('change', terapkanFilterGrid);
    });
    elemen('[data-reset-grid-filters]', root)?.addEventListener('click', () => {
        const kelas = elemen('[data-filter-kelas]', root);
        const status = elemen('[data-filter-status]', root);
        const sesiKosong = elemen('[data-toggle-empty-session]', root);

        if (kelas) {
            kelas.value = '';
            kelas.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (status) {
            status.value = '';
            status.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (sesiKosong) {
            sesiKosong.checked = false;
            sesiKosong.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });
    elemen('[data-filter-reset]', root)?.addEventListener('click', (event) => {
        event.preventDefault();
        const url = new URL(event.currentTarget.href || window.location.href, window.location.origin);
        const tahun = elemen('input[name="tahun_ajaran"]', root)?.value
            ?? url.searchParams.get('tahun_ajaran') ?? '';
        const semester = elemen('input[name="semester"]', root)?.value
            ?? url.searchParams.get('semester') ?? '';
        const param = new URLSearchParams();
        if (tahun) param.set('tahun_ajaran', tahun);
        if (semester) param.set('semester', semester);
        if (state.view) param.set('view', state.view);
        url.search = param.toString();
        window.location.assign(url.toString());
    });
    elemen('[data-toggle-empty-session]', root)?.addEventListener('change', (event) => {
        state.tampilkanKosong = event.target.checked;
        terapkanSesiKosong();
    });
    daftarElemen('[data-list-filter]', root).forEach((tombol) => {
        tombol.addEventListener('click', () => {
            state.filter = tombol.dataset.listFilter;
            terapkanFilterDaftar();
        });
    });
    daftarElemen('[data-list-hari], [data-list-kelas]', root).forEach((select) => {
        select.addEventListener('change', terapkanFilterDaftar);
    });
    document.addEventListener('saskansa:pagination:updated', (event) => {
        const region = event.detail?.region;
        if (region && root.contains(region)) {
            terapkanFilterDaftar();
        }
    });
    if (adminSearch) {
        daftarElemen('[data-cari]', root).forEach((input) => {
            input.addEventListener('input', () => terapkanCari(input.value, input));
            input.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                terapkanCari(input.value, input);
            });
        });
    } else {
        elemen('[data-list-search]', root)?.addEventListener('input', terapkanFilterDaftar);
    }

    elemen('[data-week-prev]', root)?.addEventListener('click', () => {
        state.weekOffset -= 1;
        terapkanPekan();
    });
    elemen('[data-week-next]', root)?.addEventListener('click', () => {
        state.weekOffset += 1;
        terapkanPekan();
    });
    elemen('[data-week-today]', root)?.addEventListener('click', () => {
        state.weekOffset = 0;
        terapkanPekan();
    });

    elemen('[data-periode-button]', root)?.addEventListener('click', () => {
        notifikasi('Periode pembelajaran mengikuti pengaturan akademik yang sedang berjalan.');
    });
    tombolEkspor?.addEventListener('click', jalankanEkspor);
    elemen('[data-lihat-bentrok]', root)?.addEventListener('click', () => {
        state.view = 'daftar';
        state.filter = 'bentrok';
        terapkanTampilan();
        terapkanFilterDaftar();
        simpanTampilan();
        jadwalkanGulirTampilan('daftar');
    });

    daftarElemen('[data-buka-penyesuaian]', root).forEach((tombol) => {
        tombol.addEventListener('click', () => bukaPenyesuaian(tombol.dataset.fokusBentrok ?? ''));
    });
    daftarElemen('[data-tutup-penyesuaian]', root).forEach((tombol) => {
        tombol.addEventListener('click', () => tutupOverlay(overlayPenyesuaian));
    });
    daftarElemen('[data-tutup-jadwal-modal]', root).forEach((tombol) => {
        tombol.addEventListener('click', () => tutupOverlay(overlayForm));
    });
    daftarElemen('[data-atur-ulang-bentrok]', root).forEach((tombol) => {
        tombol.addEventListener('click', () => bukaBentrok(tombol.dataset.bentrokJadwalId ?? 0));
    });
    daftarElemen('[data-tutup-bentrok]', root).forEach((tombol) => {
        tombol.addEventListener('click', tutupBentrok);
    });
    elemen('[data-bentrok-simpan]', root)?.addEventListener('click', simpanBentrok);
    elemen('[data-bentrok-coba-lagi]', root)?.addEventListener('click', muatDetailBentrok);
    [overlayForm, overlayPenyesuaian, overlayBentrok].forEach((overlay) => {
        overlay?.addEventListener('mousedown', (event) => {
            if (event.target !== overlay) return;
            if (overlay === overlayBentrok) tutupBentrok();
            else tutupOverlay(overlay);
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        if (overlayForm?.dataset.open === 'true') tutupOverlay(overlayForm);
        else if (overlayBentrok?.dataset.open === 'true') tutupBentrok();
        else if (overlayPenyesuaian?.dataset.open === 'true') tutupOverlay(overlayPenyesuaian);
    });

    document.addEventListener('saskansa:delete-success', (event) => {
        if (event.detail?.jenis !== 'jadwal') return;
        const id = Number(event.detail.id);
        if (! Number.isFinite(id) || id <= 0) return;

        const indeks = items.findIndex((item) => Number(item.id) === id);
        if (indeks >= 0) items.splice(indeks, 1);

        daftarSaran = daftarSaran.filter((item) => Number(item.id) !== id);
        grupBentrok = grupBentrok
            .map((grup) => ({
                ...grup,
                items: (grup.items ?? []).filter((item) => Number(item.id) !== id),
                alternatif: (grup.alternatif ?? []).filter((item) => Number(item.id) !== id),
            }))
            .map((grup) => ({ ...grup, jumlah: (grup.items ?? []).length }))
            .filter((grup) => (grup.items ?? []).length > 1);

        daftarElemen('[data-saran-check], [data-bentrok-pilih]', root)
            .filter((el) => Number(el.dataset.id) === id)
            .forEach((el) => {
                if (el.matches('[data-saran-check]')) el.closest('label')?.remove();
                else el.closest('div.rounded-lg')?.remove();
            });

        daftarElemen(`[data-jadwal-chip][data-id="${id}"], [data-live-item][data-id="${id}"]`, root)
            .forEach((el) => el.remove());

        sinkronkanRingkasan();
        terapkanHari();
        terapkanFilterGrid();
        terapkanFilterDaftar();
        terapkanCariItemLive();
        perbaruiJam();
        perbaruiEmptyCari();
        hitungPerubahan();
    });

    daftarElemen('[data-tambah-jadwal-trigger]', root).forEach((tombol) => {
        tombol.addEventListener('click', () => {
            if (!tombol.disabled) bukaForm('tambah');
        });
    });

    root.addEventListener('click', (event) => {
        const publikasiSemua = event.target.closest('[data-publikasikan-semua]');
        if (publikasiSemua) {
            event.preventDefault();
            if (!publikasiSemua.disabled) publikasikanJadwal();
            return;
        }

        const publikasi = event.target.closest('[data-publikasikan-jadwal]');
        if (publikasi) {
            event.preventDefault();
            publikasikanJadwal(Number(publikasi.dataset.id ?? 0));
            return;
        }

        const edit = event.target.closest('[data-edit-jadwal-trigger]');
        if (edit) {
            event.preventDefault();
            const item = items.find((siswa) => String(siswa.id) === String(edit.dataset.id));
            if (!item) return;
            const waktuTersimpan = String(item.tersimpan ?? '').split('–');
            bukaForm('edit', {
                id: item.id,
                guruId: edit.dataset.guruId || item.guru_id || '',
                hari: item.hari,
                mapel: item.mapel_id,
                mapelNama: item.mapel,
                rombel: `${item.kelas}|${item.jurusan}`,
                sesiId: item.sesi_id,
                ruang: item.ruang,
                roomId: item.room_id,
                jamLama: item.tersimpan,
                mulai: waktuTersimpan[0] ?? '',
                selesai: waktuTersimpan[1] ?? '',
            });
            return;
        }

        const more = event.target.closest('[data-more-toggle]');
        if (more) {
            event.stopPropagation();
            const menu = elemen('[data-more-menu]', more.parentElement);
            const akanDibuka = menu?.classList.contains('hidden');
            daftarElemen('[data-more-menu]', root).forEach((item) => item.classList.add('hidden'));
            daftarElemen('[data-more-toggle]', root).forEach((item) => item.setAttribute('aria-expanded', 'false'));
            if (menu && akanDibuka) {
                menu.classList.remove('hidden');
                more.setAttribute('aria-expanded', 'true');
            }
            return;
        }

        if (!event.target.closest('[data-more-menu]')) {
            daftarElemen('[data-more-menu]', root).forEach((item) => item.classList.add('hidden'));
            daftarElemen('[data-more-toggle]', root).forEach((item) => item.setAttribute('aria-expanded', 'false'));
        }
    });

    if (form) {
        let menungguKonfirmasi = false;
        let sedangMenyimpan = false;

        elemen('#jadwal-hari', form)?.addEventListener('change', () => {
            aturHariTerpilih();
            aturSesiTerisi();
            muatRuanganTersedia();
            cekBentrok();
        });
        daftarElemen('[data-hari-pilih]', form).forEach((tombol) => {
            tombol.addEventListener('click', () => {
                elemen('#jadwal-hari', form).value = tombol.dataset.hariPilih;
                aturHariTerpilih();
                aturSesiTerisi();
                window.saskansaChange?.refresh?.(form);
                window.saskansaKelasSelector?.refresh?.(form);
                muatRuanganTersedia();
                cekBentrok();
            });
        });
        daftarElemen('[data-sesi-pilih]', form).forEach((tombol) => {
            tombol.addEventListener('click', () => {
                if (tombol.disabled) return;
                elemen('#jadwal-sesi', form).value = tombol.dataset.id;
                aturSesiTerisi();
                window.saskansaChange?.refresh?.(form);
                window.saskansaKelasSelector?.refresh?.(form);
                muatRuanganTersedia();
                cekBentrok();
            });
        });
        elemen('#jadwal-guru', form)?.addEventListener('change', () => sinkronGuru());
        elemen('#jadwal-rombel', form)?.addEventListener('change', () => {
            if (root.dataset.sudutPandang !== 'guru') {
                const mapelInput = elemen('#jadwal-mapel', form);
                if (mapelInput) mapelInput.value = '';
                sinkronPilihanGuru();
            }
            sinkronMapel();
        });
        elemen('#jadwal-mapel-pilih', form)?.addEventListener('change', (event) => {
            const select = event.currentTarget;
            const hidden = elemen('#jadwal-mapel', form);
            const tampil = elemen('#jadwal-mapel-tampil', form);
            if (hidden) hidden.value = select.value;
            const pilihan = select.selectedOptions[0];
            if (tampil && pilihan?.value) tampil.value = pilihan.textContent;
            sinkronPilihanGuru();
            window.saskansaChange?.refresh?.(form);
            cekBentrok();
        });
        elemen('#jadwal-ruang', form)?.addEventListener('change', (event) => {
            state.roomIdPilihan = String(event.currentTarget.value ?? '');
            muatRuanganTersedia();
            cekBentrok();
        });
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (root.dataset.sudutPandang === 'guru') {
                const rombel = elemen('#jadwal-rombel', form)?.value ?? '';
                const mapelId = String(elemen('#jadwal-mapel', form)?.value ?? '');
                const pasanganValid = state.penugasanAktif.some((item) => item.rombel === rombel && String(item.mapel_id) === mapelId);
                if (state.penugasanMemuat || !pasanganValid) {
                    elemen('[data-kelas-kosong]', form)?.classList.remove('hidden');
                    return;
                }
            }
            if (menungguKonfirmasi || sedangMenyimpan) return;

            const edit = form.dataset.mode === 'edit';
            if (edit && window.saskansaChange?.get?.(form) && !window.saskansaChange.dirty(form)) {
                return;
            }

            menungguKonfirmasi = true;
            try {
                const setuju = await mintaKonfirmasiSimpan(
                    edit ? 'Simpan Perubahan?' : 'Simpan Jadwal?',
                    edit
                        ? 'Apakah Anda yakin ingin menyimpan perubahan jadwal pelajaran ini?'
                        : 'Apakah Anda yakin ingin menyimpan jadwal pelajaran ini?'
                );
                if (!setuju) return;

                sedangMenyimpan = true;
                const label = elemen('[data-label-simpan]', root);
                if (label) label.textContent = 'Menyimpan...';
                const tombolSimpan = daftarElemen('[data-simpan-utama], [data-simpan-lagi]', root);
                tombolSimpan.forEach((tombol) => {
                    tombol.dataset.loading = '1';
                });
                if (window.saskansaChange?.get?.(form)) {
                    window.saskansaChange.busy(form, true);
                } else {
                    tombolSimpan.forEach((tombol) => {
                        tombol.disabled = true;
                    });
                }
                form.submit();
            } finally {
                menungguKonfirmasi = false;
            }
        });
    }

    const selectSemua = elemen('[data-saran-semua]', root);
    selectSemua?.addEventListener('change', () => {
        daftarElemen('[data-saran-check]', root).forEach((checkbox) => {
            checkbox.checked = selectSemua.checked;
        });
        hitungPerubahan();
    });
    daftarElemen('[data-saran-check]', root).forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
            selectSemua.checked = daftarElemen('[data-saran-check]', root).every((item) => item.checked);
            hitungPerubahan();
        });
    });
    daftarElemen('[data-bentrok-pilih]', root).forEach((select) => {
        select.addEventListener('change', hitungPerubahan);
    });

    const tombolLain = elemen('[data-saran-lain]', root);
    if (tombolLain) {
        const teksAwal = tombolLain.textContent.trim();
        let terbuka = false;
        tombolLain.addEventListener('click', () => {
            terbuka = !terbuka;
            daftarElemen('[data-saran-extra="1"]', root).forEach((baris) => {
                baris.hidden = !terbuka;
            });
            tombolLain.textContent = terbuka ? 'Sembunyikan jadwal lainnya' : teksAwal;
        });
    }

    elemen('[data-terapkan]', root)?.addEventListener('click', async () => {
        const perubahan = [];
        daftarElemen('[data-saran-check]:checked', root).forEach((checkbox) => {
            perubahan.push({
                id: Number(checkbox.dataset.id),
                sesi_id: Number(checkbox.dataset.sesiId),
            });
        });
        daftarElemen('[data-bentrok-pilih]', root).forEach((select) => {
            if (select.value === '') return;
            perubahan.push({
                id: Number(select.dataset.id),
                sesi_id: Number(select.value),
            });
        });
        if (perubahan.length === 0) {
            notifikasi('Pilih minimal satu perubahan.', false);
            return;
        }
        const body = new FormData();
        body.set('intent', 'sesuaikan-massal');
        perubahan.forEach((item, index) => {
            body.set(`perubahan[${index}][id]`, String(item.id));
            body.set(`perubahan[${index}][sesi_id]`, String(item.sesi_id));
        });
        const tombol = elemen('[data-terapkan]', root);
        const label = elemen('[data-terapkan-label]', root);
        const teksAwal = label?.textContent ?? '';
        if (tombol) tombol.disabled = true;
        if (label) label.textContent = 'Menerapkan...';
        try {
            const hasil = await kirimIntent(body, 'Perubahan gagal diterapkan.');
            selesaiPerubahan(hasil.message);
        } catch (error) {
            notifikasi(error.message, false);
        } finally {
            if (label) label.textContent = teksAwal;
            if (tombol) tombol.disabled = false;
        }
    });

    daftarElemen('[data-undo-batch]', root).forEach((tombol) => {
        tombol.addEventListener('click', async () => {
            const setuju = await konfirmasi('Batalkan penyesuaian?', 'Jadwal akan dikembalikan ke jam sebelum perubahan ini diterapkan.');
            if (!setuju) return;
            const body = new FormData();
            body.set('intent', 'batalkan-penyesuaian');
            body.set('batch', tombol.dataset.undoBatch);
            const teksAwal = tombol.textContent.trim();
            tombol.disabled = true;
            tombol.textContent = 'Membatalkan...';
            try {
                const hasil = await kirimIntent(body, 'Penyesuaian gagal dibatalkan.');
                selesaiPerubahan(hasil.message);
            } catch (error) {
                notifikasi(error.message, false);
            } finally {
                tombol.disabled = false;
                tombol.textContent = teksAwal;
            }
        });
    });

    const topbar = elemen('header.sticky');
    const perbaruiTopbar = () => topbar?.classList.toggle('jg-topbar-scroll', window.scrollY > 4);
    window.addEventListener('scroll', perbaruiTopbar, { passive: true });
    perbaruiTopbar();

    state.tampilkanKosong = elemen('[data-toggle-empty-session]', root)?.checked ?? false;
    sinkronkanRingkasan();
    terapkanTampilan();
    terapkanPekan();
    terapkanHari();
    terapkanFilterGrid();
    terapkanFilterDaftar();
    terapkanCariItemLive();
    perbaruiEmptyCari();
    hitungPerubahan();
    if (form) elemen('[data-kelas-loading]', form)?.remove();

    if (root.dataset.bukaModal === '1' && form) {
        bukaForm(root.dataset.modeAwal, {
            id: form.dataset.jadwalId,
            guruId: root.dataset.guruAwalId || elemen('#jadwal-guru', form)?.value || '',
            hari: elemen('#jadwal-hari', form)?.value,
            rombel: elemen('#jadwal-rombel', form)?.value,
            roomId: elemen('#jadwal-ruang', form)?.value,
            sesiId: elemen('#jadwal-sesi', form)?.value,
            mapel: elemen('#jadwal-mapel', form)?.value,
            mapelNama: elemen('#jadwal-mapel-tampil', form)?.value,
            jamLama: root.dataset.jamLama,
        });
    }

    window.setInterval(perbaruiJam, 60000);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initJadwalGuru);
} else {
    initJadwalGuru();
}
