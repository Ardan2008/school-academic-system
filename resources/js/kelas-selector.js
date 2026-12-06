const normalTeks = (nilai) => String(nilai ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[•·]/g, ' ')
    .replace(/\s+/g, ' ')
    .toLowerCase()
    .trim();

const tingkatDari = (teks) => {
    const cocok = String(teks ?? '').match(/(?<!\d)(10|11|12)(?!\d)/);
    return cocok ? cocok[1] : '';
};

const inisialisasiKelasSelector = (root) => {
    const select = root.querySelector('[data-ks-select]');
    const trigger = root.querySelector('[data-ks-trigger]');
    const panel = root.querySelector('[data-ks-panel]');
    const list = root.querySelector('[data-ks-list]');
    if (!select || !trigger || !panel || !list) return;

    const search = root.querySelector('[data-ks-search]');
    const clear = root.querySelector('[data-ks-clear]');
    const count = root.querySelector('[data-ks-count]');
    const empty = root.querySelector('[data-ks-empty]');
    const label = root.querySelector('[data-ks-label]');
    const loading = root.querySelector('[data-ks-loading]');
    const levelWrap = root.querySelector('[data-ks-levels]');
    const mode = root.dataset.mode === 'form' ? 'form' : 'filter';
    const selectedWithDetail = root.dataset.ksSelectedDetail === 'true';
    const placeholder = select.options[0]?.textContent?.trim() || (mode === 'form' ? 'Pilih Kelas' : 'Semua Kelas');

    let level = 'all';
    let query = '';
    let timer = null;
    let opsi = [];
    const panelParent = panel.parentElement;
    const panelNext = panel.nextElementSibling;

    const bacaOpsi = () => {
        opsi = Array.from(select.options)
            .slice(1)
            .filter((option) => !option.hidden && !option.disabled)
            .map((option) => ({
                value: String(option.value ?? ''),
                label: String(option.textContent ?? '').trim(),
                tingkat: String(option.dataset.tingkat || tingkatDari(option.textContent)),
                detail: String(option.dataset.detail ?? option.dataset.jurusan ?? ''),
                search: String(option.dataset.search ?? ''),
            }))
            .filter((item) => item.value !== '');
    };

    const teksOpsi = (item) => normalTeks(item.search || `${item.label} ${item.detail} ${item.value}`);

    const render = () => {
        bacaOpsi();
        const placeholderSekarang = select.options[0]?.textContent?.trim() || placeholder;
        const cocok = opsi.filter((item) => {
            const cocokLevel = level === 'all' || item.tingkat === level;
            const cocokQuery = query === '' || teksOpsi(item).includes(query);
            return cocokLevel && cocokQuery;
        });
        const aktifQuery = query !== '' || level !== 'all';
        const pesanKosong = opsi.length === 0
            ? (empty?.dataset.emptyAssigned || 'Belum ada kelas yang ditugaskan.')
            : (empty?.dataset.emptyDefault || 'Kelas tidak ditemukan');

        const fragments = document.createDocumentFragment();
        if (mode === 'filter') {
            const semua = document.createElement('button');
            semua.type = 'button';
            semua.className = 'ks-option';
            semua.dataset.ksOption = '';
            semua.dataset.value = '';
            semua.dataset.tingkat = 'all';
            semua.setAttribute('role', 'option');
            semua.setAttribute('aria-selected', select.value === '' ? 'true' : 'false');
            const semuaTeks = document.createElement('span');
            semuaTeks.className = 'ks-option-text';
            semuaTeks.textContent = placeholderSekarang;
            const semuaCheck = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            semuaCheck.setAttribute('class', 'ks-option-check');
            semuaCheck.setAttribute('viewBox', '0 0 24 24');
            const semuaPath = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            semuaPath.setAttribute('d', 'm5 13 4 4L19 7');
            semuaCheck.appendChild(semuaPath);
            semua.append(semuaTeks, semuaCheck);
            fragments.appendChild(semua);
        }

        cocok.forEach((item) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'ks-option';
            button.dataset.ksOption = '';
            button.dataset.value = item.value;
            button.dataset.tingkat = item.tingkat;
            button.setAttribute('role', 'option');
            button.setAttribute('aria-selected', select.value === item.value ? 'true' : 'false');

            const main = document.createElement('span');
            main.className = 'ks-option-main';
            const teks = document.createElement('span');
            teks.className = 'ks-option-text';
            teks.textContent = item.label;
            main.appendChild(teks);
            const labelSudahMemuatDetail = item.detail !== '' && item.label.includes(` • ${item.detail}`);
            if (item.detail !== '' && !labelSudahMemuatDetail) {
                const detail = document.createElement('span');
                detail.className = 'ks-option-detail';
                detail.textContent = item.detail;
                main.appendChild(detail);
            }

            const check = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            check.setAttribute('class', 'ks-option-check');
            check.setAttribute('viewBox', '0 0 24 24');
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', 'm5 13 4 4L19 7');
            check.appendChild(path);

            button.append(main, check);
            fragments.appendChild(button);
        });

        list.replaceChildren(fragments);
        if (count) count.textContent = `${cocok.length} kelas ${aktifQuery ? 'ditemukan' : 'tersedia'}`;
        if (empty) {
            empty.textContent = pesanKosong;
            empty.hidden = cocok.length > 0 || (mode === 'filter' && !aktifQuery);
        }
        if (clear) clear.hidden = query === '';

        const terpilih = opsi.find((item) => item.value === select.value);
        const detailTerpilih = terpilih?.detail || terpilih?.value.split('|').slice(1).join('|').trim() || '';
        const labelSudahMemuatDetail = terpilih && detailTerpilih !== '' && terpilih.label.includes(` • ${detailTerpilih}`);
        const teksTerpilih = terpilih
            ? `${terpilih.label}${selectedWithDetail && detailTerpilih && !labelSudahMemuatDetail ? ` \u2022 ${detailTerpilih}` : ''}`
            : placeholderSekarang;
        if (label) {
            label.textContent = teksTerpilih;
            label.title = teksTerpilih;
        }
        if (terpilih) trigger.title = teksTerpilih;
        else trigger.removeAttribute('title');
        if (select.value !== '') trigger.classList.remove('ks-trigger--invalid');

        levelWrap?.querySelectorAll('[data-ks-level]').forEach((button) => {
            button.setAttribute('aria-pressed', button.dataset.ksLevel === level ? 'true' : 'false');
        });
        trigger.disabled = select.disabled;
    };

    const posisikanPanel = () => {
        const rect = trigger.getBoundingClientRect();
        const lebar = Math.max(rect.width, 240);
        const tinggi = panel.offsetHeight || 320;
        const kiri = Math.min(Math.max(8, rect.left), Math.max(8, window.innerWidth - lebar - 8));
        const bawah = window.innerHeight - rect.bottom - 8;
        const atas = bawah < tinggi && rect.top > tinggi + 8
            ? Math.max(8, rect.top - tinggi - 6)
            : Math.min(rect.bottom + 6, Math.max(8, window.innerHeight - tinggi - 8));

        panel.style.width = `${lebar}px`;
        panel.style.left = `${kiri}px`;
        panel.style.top = `${atas}px`;
    };

    const tutup = () => {
        if (panel.hidden && !panel.classList.contains('ks-panel--floating')) return;
        panel.hidden = true;
        panel.classList.remove('ks-panel--floating');
        panel.removeAttribute('style');
        if (panelParent && !panelParent.contains(panel)) {
            if (panelNext && panelNext.parentElement === panelParent) panelParent.insertBefore(panel, panelNext);
            else panelParent.appendChild(panel);
        }
        trigger.setAttribute('aria-expanded', 'false');
    };

    const buka = () => {
        document.dispatchEvent(new CustomEvent('saskansa:ks-open', { detail: { panel } }));
        render();
        loading?.setAttribute('hidden', '');
        document.body.appendChild(panel);
        panel.classList.add('ks-panel--floating');
        panel.hidden = false;
        posisikanPanel();
        trigger.setAttribute('aria-expanded', 'true');
        window.setTimeout(() => search?.focus(), 0);
    };

    document.addEventListener('saskansa:ks-open', (event) => {
        if (event.detail?.panel !== panel && !panel.hidden) {
            tutup();
        }
    });

    trigger.addEventListener('click', () => {
        if (trigger.disabled) return;
        if (panel.hidden) buka();
        else tutup();
    });

    if (select.hasAttribute('data-ks-required')) {
        select.closest('form')?.addEventListener('submit', (event) => {
            if (select.disabled || select.value !== '') return;
            event.preventDefault();
            trigger.classList.add('ks-trigger--invalid');
            buka();
            trigger.focus();
        });
    }

    document.addEventListener('click', (event) => {
        if (!root.contains(event.target) && !panel.contains(event.target)) tutup();
    });

    window.addEventListener('resize', () => {
        if (!panel.hidden) posisikanPanel();
    });
    window.addEventListener('scroll', () => {
        if (!panel.hidden) posisikanPanel();
    }, { passive: true });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden) {
            event.preventDefault();
            event.stopPropagation();
            tutup();
            trigger.focus();
        }
    }, true);

    search?.addEventListener('input', (event) => {
        window.clearTimeout(timer);
        const nilai = normalTeks(event.target.value);
        timer = window.setTimeout(() => {
            query = nilai;
            render();
        }, 140);
    });

    clear?.addEventListener('click', () => {
        if (search) search.value = '';
        query = '';
        render();
        search?.focus();
    });

    levelWrap?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-ks-level]');
        if (!button) return;
        level = button.dataset.ksLevel || 'all';
        render();
    });

    list.addEventListener('click', (event) => {
        const button = event.target.closest('[data-ks-option]');
        if (!button) return;
        select.value = button.dataset.value ?? '';
        select.dispatchEvent(new Event('change', { bubbles: true }));
        if (root.hasAttribute('data-ks-auto-submit')) {
            select.closest('form')?.requestSubmit?.();
        }
        tutup();
        trigger.focus();
    });

    const valueDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
    if (valueDesc?.get && valueDesc?.set) {
        Object.defineProperty(select, 'value', {
            configurable: true,
            get() {
                return valueDesc.get.call(this);
            },
            set(nilai) {
                valueDesc.set.call(this, nilai);
                render();
            },
        });
    }

    select.addEventListener('change', render);
    root.__saskansaKelasRender = render;
    const pengamat = new MutationObserver(() => render());
    pengamat.observe(select, {
        childList: true,
        characterData: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['disabled', 'hidden'],
    });
    render();
    loading?.setAttribute('hidden', '');
};

const pasangKelasSelector = () => {
    document.querySelectorAll('body > .ks-panel--floating').forEach((panel) => {
        const id = panel.id?.replace(/-panel$/, '');
        if (!id || !document.getElementById(`${id}-trigger`)) {
            panel.remove();
        }
    });
    document.querySelectorAll('[data-kelas-selector]').forEach((root) => {
        if (root.dataset.ksReady === '1') {
            root.__saskansaKelasRender?.();
            return;
        }
        root.dataset.ksReady = '1';
        inisialisasiKelasSelector(root);
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', pasangKelasSelector);
} else {
    pasangKelasSelector();
}

document.addEventListener('saskansa:pagination:updated', pasangKelasSelector);

window.saskansaKelasSelector = { refresh: pasangKelasSelector };
