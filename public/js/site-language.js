(() => {
    const control = document.querySelector('#site-language');
    if (!control) return;

    const originalText = new Map();
    const originalAttributes = new Map();
    const excluded = 'script, style, textarea, [translate="no"], [contenteditable]';
    const headingsAndControls = 'h1,h2,h3,h4,h5,h6,legend,label,button,summary,option,dt,a,.eyebrow';
    const latinWords = /\p{Script=Latin}+(?:['’]\p{Script=Latin}+)*/gu;
    const minorWords = new Set('a an and as at but by for in nor of on or per the to via with'.split(' '));
    const attributes = ['aria-label', 'placeholder', 'alt', 'title', 'content'];
    let catalogue;
    let selected = 'en';

    function savedLanguage(value) {
        try {
            if (value) localStorage.setItem('matrimony.language', value);
            return localStorage.getItem('matrimony.language');
        } catch {
            return null;
        }
    }

    function translate(value, strings) {
        const key = value.trim().replace(/\s+/g, ' ');
        if (!key) return value;
        if (Object.hasOwn(strings, key)) return value.replace(value.trim(), strings[key]);
        const years = key.match(/^(\d+) years · (.+)$/);
        if (years) return years[1] + ' வயது · ' + (strings[years[2]] ?? years[2]);
        const cityHeading = key.match(/^(Grooms in|Brides in|Matrimony in|Meet Tamil matrimony profiles in) (.+)$/);
        if (cityHeading) return (strings[cityHeading[2]] ?? cityHeading[2]) + ' ' + (strings[cityHeading[1]] ?? cityHeading[1]);
        const cityLink = key.match(/^(.+) matrimony$/i);
        if (cityLink && Object.hasOwn(strings, cityLink[1])) return strings[cityLink[1]] + ' திருமணத் தளம்';
        return value;
    }

    function titleCase(value) {
        if (/https?:|\S@\S/.test(value)) return value;
        const count = [...value.matchAll(latinWords)].length;
        let index = 0;
        return value.replace(latinWords, word => {
            const edge = index === 0 || index === count - 1;
            index++;
            return edge || !minorWords.has(word) ? word[0].toUpperCase() + word.slice(1) : word;
        });
    }

    async function apply(language) {
        selected = language;
        if (language === 'ta') {
            catalogue ??= fetch(control.dataset.translations).then(response => {
                if (!response.ok) throw new Error('Translation catalogue unavailable');
                return response.json();
            }).catch(() => { catalogue = null; return null; });
        }
        const strings = language === 'ta' ? await catalogue : {};
        if (selected !== language) return;
        if (!strings) {
            control.value = 'en';
            return;
        }

        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        while (walker.nextNode()) {
            const node = walker.currentNode;
            const parent = node.parentElement;
            if (parent.closest(excluded)) continue;
            const original = originalText.get(node) ?? node.nodeValue;
            const display = language === 'en' && parent.closest(headingsAndControls)
                ? titleCase(original) : translate(original, strings);
            if (display === node.nodeValue) continue;
            if (parent.matches('option') && !parent.hasAttribute('value')) parent.setAttribute('value', parent.value);
            if (display !== original) originalText.set(node, original);
            node.nodeValue = display;
        }
        document.querySelectorAll('[aria-label], [placeholder], img[alt], [title], meta[name="description"]').forEach(element => {
            if (element.closest(excluded)) return;
            const originals = originalAttributes.get(element) ?? {};
            attributes.forEach(attribute => {
                if (!element.hasAttribute(attribute)) return;
                const original = originals[attribute] ?? element.getAttribute(attribute);
                const translated = translate(original, strings);
                if (translated !== original) originals[attribute] = original;
                element.setAttribute(attribute, translated);
            });
            originalAttributes.set(element, originals);
        });
        const title = control.dataset.originalTitle.split(' | ');
        document.title = title.map(part => language === 'en' ? titleCase(part) : translate(part, strings)).join(' | ');
        document.documentElement.lang = language;
        savedLanguage(language);
    }

    control.dataset.originalTitle = document.title;
    control.value = savedLanguage() === 'ta' ? 'ta' : 'en';
    apply(control.value);
    control.addEventListener('change', () => apply(control.value));
    document.addEventListener('matrimony:content-updated', () => apply(control.value));
})();
