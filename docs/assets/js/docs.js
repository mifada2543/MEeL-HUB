const DOCS = {
    en: {
        label: 'English',
        flag: '🇬🇧',
        nav: [
            ['index',             '🏠 Home'],
            ['installation',      '🚀 Install'],
            ['configuration',     '⚙️ Config'],
            ['modules',           '🏗️ Modules'],
            ['api',               '🔌 API'],
            ['security',          '🔒 Security'],
            ['development',       '👨‍💻 Dev'],
            ['testing',           '🧪 Test'],
            ['troubleshooting',   '🔧 Troubleshoot'],
            ['pwa',               '📱 PWA'],
            ['arcade/index',         '🕹️ Arcade'],
            ['arcade/games',         '🎮 Games'],
            ['arcade/configuration', '⚙️ Arcade Config'],
            ['arcade/development',   '👨‍💻 Arcade Dev'],
            ['arcade/migration',     '🗄️ Arcade DB'],
            ['arcade/testing',       '🧪 Arcade Test'],
            ['arcade/chess-ai',      '♟️ MEeL-Chess'],
            ['arcade/benchmark',     '📊 Elo Benchmark'],
            ['arcade/api',           '🔌 Rhythm API'],
            ['download',          '🤖 Download'],
        ]
    },
    id: {
        label: 'Indonesia',
        flag: '🇮🇩',
        nav: [
            ['index',             '🏠 Beranda'],
            ['installation',      '🚀 Instalasi'],
            ['configuration',     '⚙️ Konfigurasi'],
            ['modules',           '🏗️ Modul'],
            ['api',               '🔌 API'],
            ['security',          '🔒 Keamanan'],
            ['development',       '👨‍💻 Dev'],
            ['testing',           '🧪 Test'],
            ['troubleshooting',   '🔧 Troubleshoot'],
            ['pwa',               '📱 PWA'],
            ['arcade/index',         '🕹️ Arcade'],
            ['arcade/games',         '🎮 Game'],
            ['arcade/configuration', '⚙️ Konfigurasi Arcade'],
            ['arcade/development',   '👨‍💻 Dev Arcade'],
            ['arcade/migration',     '🗄️ DB Arcade'],
            ['arcade/testing',       '🧪 Test Arcade'],
            ['arcade/chess-ai',      '♟️ MEeL-Chess'],
            ['arcade/benchmark',     '📊 Benchmark Elo'],
            ['arcade/api',           '🔌 API Rhythm'],
            ['download',          '🤖 Download'],
        ]
    }
};

async function loadPartial(url, targetId) {
    try {
        const res = await fetch(url);
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const html = await res.text();
        const el = document.getElementById(targetId);
        if (el) el.innerHTML = html;
        return true;
    } catch (err) {
        console.warn(`[docs.js] Failed to load partial: ${url}`, err.message);
        return false;
    }
}

function getDocParams() {
    const p = new URLSearchParams(window.location.search);
    return {
        lang: (p.get('lang') || 'en').toLowerCase(),
        file: p.get('file') || 'index'
    };
}

function renderNavbar(lang, activeFile) {
    const docs = DOCS[lang] || DOCS.en;
    const otherLang = lang === 'en' ? 'id' : 'en';
    const otherDocs = DOCS[otherLang];

    const linksContainer = document.getElementById('nav-links');
    const langSwitch = document.getElementById('lang-switch');

    if (!linksContainer) return;

    let linksHtml = '';
    docs.nav.forEach(([slug, label]) => {
        const active = slug === activeFile ? 'active' : '';
        linksHtml += `<a href="?lang=${lang}&file=${slug}" class="nav-link ${active}">${label}</a>`;
    });
    linksContainer.innerHTML = linksHtml;

    if (langSwitch) {
        langSwitch.href = `?lang=${otherLang}&file=${activeFile}`;
        langSwitch.textContent = `${otherDocs.flag} ${otherDocs.label}`;
    }
}

const DOC_STATE = { lang: 'en', file: 'index' };

async function loadDoc(lang, file) {
    DOC_STATE.lang = lang;
    DOC_STATE.file = file;

    const loading = document.getElementById('loading');
    const content = document.getElementById('content');
    const error = document.getElementById('error');
    const errorMsg = document.getElementById('errorMsg');

    if (!content) return;

    if (loading) loading.style.display = 'flex';
    if (content) content.style.display = 'none';
    if (error) error.style.display = 'none';

    renderNavbar(lang, file);

    const mdPath = `${lang}/${file}.md`;

    try {
        if (typeof marked === 'undefined') {
            throw new Error('Markdown parser (marked.js) not loaded. Check network tab to verify the library is accessible.');
        }

        const res = await fetch(mdPath);
        if (!res.ok) throw new Error(`HTTP ${res.status}: ${res.statusText}`);

        const md = await res.text();
        const html = marked.parse(md, { gfm: true });

        const baseDir = file.includes('/') ? file.slice(0, file.lastIndexOf('/') + 1) : '';
        const fixedHtml = html.replace(
            /href="([^"]+)\.md"/g,
            (match, path) => {
                if (!path.includes('://') && !path.startsWith('#')) {
                    const resolved = new URL(path, `https://docs.local/${baseDir}`).pathname.slice(1);
                    return `href="?lang=${lang}&file=${resolved}"`;
                }
                return match;
            }
        );

        content.innerHTML = fixedHtml;

        if (loading) loading.style.display = 'none';
        content.style.display = 'block';

        const titleEl = content.querySelector('h1');
        document.title = titleEl
            ? titleEl.textContent.replace(/[:|].*/, '').trim() + ' | MEeL Docs'
            : 'MEeL Documentation';

    } catch (err) {
        if (loading) loading.style.display = 'none';
        if (error) {
            error.style.display = 'block';
            if (errorMsg) errorMsg.textContent = `Failed to load ${mdPath}: ${err.message}`;
        }
        document.title = 'Not Found | MEeL Docs';
    }
}

async function loadFooter() {
    await loadPartial('partials/footer.html', 'footer');
}

function initDocViewer() {
    const params = getDocParams();
    DOC_STATE.lang = params.lang;
    DOC_STATE.file = params.file;
    loadDoc(params.lang, params.file);
}

document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('content')) {
        initDocViewer();
    }
    loadFooter();
});
