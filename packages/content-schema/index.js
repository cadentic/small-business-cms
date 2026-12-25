/**
 * Shared shapes of the CMS JSON content, used by the Nuxt front end and the tests.
 * The Laravel API (apps/api/app/Builder) enforces the same rules when it saves.
 */

export const NAME = /^[A-Za-z0-9_-]{1,80}$/;
export const TYPE = /^[A-Za-z0-9._-]{1,100}$/;

/** Builder template => the public route that shows pages of that template. */
export const PAGE_ROUTES = {
    main: '/client_main/',
    inner: '/client_inner/',
    inner2: '/client_inner2/',
    inner3: '/client_inner3/',
    inner4: '/client_inner4/',
    innerblank: '/client_innerblank/',
    innerblank2: '/client_innerblank2/',
};

/** The page that "/" shows. */
export const HOME = { template: 'main', name: 'client_main_content' };

/** Public path of a builder page. */
export function pagePath(template, name) {
    if (template === HOME.template && name === HOME.name) {
        return '/';
    }

    const prefix = PAGE_ROUTES[template];

    return prefix ? prefix + name : null;
}

/** The builder page shown at a public path, or null. */
export function pageFromPath(path) {
    const clean = path.replace(/\/+$/, '') || '/';

    if (clean === '/') {
        return { ...HOME };
    }

    for (const [template, prefix] of Object.entries(PAGE_ROUTES)) {
        if (clean.startsWith(prefix)) {
            const name = clean.slice(prefix.length);

            return NAME.test(name) ? { template, name } : null;
        }
    }

    return null;
}

/** Turns a menu item link into an address. */
export function linkHref(link) {
    if (!link) return '#';

    return link.type === 'page' ? pagePath(link.template, link.name) ?? '#' : link.url;
}

/** True for addresses a menu or SEO field may use: site paths, anchors, http(s), mailto: and tel:. */
export function isSafeHref(url) {
    if (typeof url !== 'string' || url === '' || url.startsWith('//')) return false;
    if (/^[a-z][a-z0-9+.-]*:/i.test(url)) return /^(https?:\/\/|mailto:|tel:)/i.test(url);

    return true;
}

/** Problems found in a page, as messages; an empty list means the page is valid. */
export function checkPage(page) {
    const errors = [];

    if (!page || typeof page !== 'object') return ['The page must be an object.'];
    if (!NAME.test(page.template ?? '')) errors.push('Invalid template name.');
    if (!NAME.test(page.name ?? '')) errors.push('Invalid page name.');
    if (typeof page.title !== 'string') errors.push('The page needs a title.');
    if (page.status && !['published', 'draft'].includes(page.status)) errors.push('Status must be published or draft.');

    errors.push(...checkSections(page.sections));

    for (const key of ['image', 'canonical']) {
        const value = page.seo?.[key];
        if (value && !/^(https?:\/\/|\/)/i.test(value)) errors.push(`SEO ${key} must start with http(s):// or /.`);
    }

    return errors;
}

/** Problems found in a list of page sections. */
export function checkSections(sections) {
    if (!Array.isArray(sections)) return ['Sections must be a list.'];

    const errors = [];
    const seen = new Set();

    sections.forEach((section, i) => {
        if (!section || typeof section !== 'object') {
            errors.push(`Section ${i + 1} must be an object.`);
            return;
        }
        if (!NAME.test(section.uid ?? '') || seen.has(section.uid)) errors.push(`Section ${i + 1} has a missing, invalid or repeated uid.`);
        seen.add(section.uid);

        if ('ref' in section) {
            if (!NAME.test(section.ref)) errors.push(`Section ${i + 1} links to an invalid shared section.`);
            if ('props' in section) errors.push(`Section ${i + 1} is linked, so it cannot hold its own props.`);
        } else if (!TYPE.test(section.type ?? '')) {
            errors.push(`Section ${i + 1} needs a valid type.`);
        }
    });

    return errors;
}

/** Problems found in a menu. */
export function checkMenu(menu) {
    if (!menu || !Array.isArray(menu.items)) return ['A menu needs an items list.'];

    const errors = [];
    const walk = (items, depth) => {
        if (depth > 4 && items.length) errors.push('Menus can be nested at most 4 levels deep.');
        for (const item of items) {
            if (!item.label || !String(item.label).trim()) errors.push('Every menu item needs a label.');
            if (item.link?.type === 'page') {
                if (!PAGE_ROUTES[item.link.template] || !NAME.test(item.link.name ?? '')) errors.push(`"${item.label}" links to an invalid page.`);
            } else if (!isSafeHref(item.link?.url ?? '#')) {
                errors.push(`"${item.label}" has an unsafe link.`);
            }
            walk(item.children ?? [], depth + 1);
        }
    };
    walk(menu.items, 1);

    return errors;
}

/** All visible text in a section's props, for llms-full.txt and search snippets. */
export function sectionText(props, out = []) {
    if (typeof props === 'string') {
        const text = props.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
        // Skip file paths, colours, class names and other values that are not prose.
        if (text && /\s/.test(text) && !/^(url\(|#[0-9a-f]{3,8}$|\.\.?\/)/i.test(text)) out.push(text);
    } else if (Array.isArray(props)) {
        props.forEach((p) => sectionText(p, out));
    } else if (props && typeof props === 'object') {
        for (const [key, value] of Object.entries(props)) {
            if (!/(img|image|src|url|icon|color|class|style|href|link_url|bg|font|size|weight|duration|delay|type)/i.test(key) || typeof value !== 'string') sectionText(value, out);
        }
    }

    return out;
}

/** Characters that are invisible or reorder text: a person doesn't see them, but an AI model reads them. */
const HIDDEN = /[\u00AD\u180E\u200B-\u200F\u202A-\u202E\u2060-\u2064\u2066-\u2069\uFEFF]|\uDB40[\uDC00-\uDC7F]/g;

/**
 * Text as a person sees it: hidden characters, HTML comments and control characters
 * removed. Used for text that AI models read (llms.txt), so nobody can hide
 * instructions for a model in a page.
 */
export function visibleText(text) {
    if (typeof text !== 'string') return '';

    return text.replace(HIDDEN, '').replace(/<!--[\s\S]*?-->/g, '').replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/g, '');
}
