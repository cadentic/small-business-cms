import { isSafeHref } from '@sbcms/content-schema';

/**
 * Helpers that read the section JSON the way the old CMS wrote it: text can be a plain
 * string or {text, text1, text2...}, links sit in "link", "url" or "href", buttons are
 * {text, link} on their own or in lists. Everything is read as plain text.
 */

/** Text from a string, a number or an object with text, text1, text2... (joined). */
export function sText(value: unknown): string {
    if (value == null) return '';
    if (typeof value === 'string') return value.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
    if (typeof value === 'number') return String(value);
    if (typeof value === 'object' && !Array.isArray(value)) {
        const v = value as Record<string, unknown>;
        return ['text', 'text1', 'text2', 'text3', 'p', 'h3']
            .map((k) => (typeof v[k] === 'string' ? sText(v[k]) : ''))
            .filter(Boolean)
            .join(' ');
    }
    return '';
}

/** Separate paragraphs: description1..3, description.text1..3, or a list of strings. */
export function paragraphs(...values: unknown[]): string[] {
    const out: string[] = [];
    for (const value of values) {
        if (typeof value === 'string') out.push(sText(value));
        else if (Array.isArray(value)) value.forEach((v) => out.push(sText(v)));
        else if (value && typeof value === 'object') {
            const v = value as Record<string, unknown>;
            if (Array.isArray(v.text)) v.text.forEach((t) => out.push(sText(t)));
            else ['text', 'text1', 'text2', 'text3'].forEach((k) => out.push(sText(v[k])));
        }
    }
    return out.filter(Boolean);
}

/** A link that is safe to put in an href, or undefined (javascript: and the like are dropped). */
export function safeHref(value: unknown): string | undefined {
    if (typeof value !== 'string') return undefined;
    const href = value.trim();
    return href && href !== '#' && isSafeHref(href) ? href : href === '#' ? '#' : undefined;
}

export type Button = { text: string; href?: string };

/** Buttons from {text, link}, [{text, link}], {buttons: [...]} or button1/button2 keys. */
export function buttons(...values: unknown[]): Button[] {
    const out: Button[] = [];
    const add = (b: any) => {
        if (!b) return;
        if (typeof b === 'string') return b.trim() && out.push({ text: b.trim() });
        if (Array.isArray(b)) return b.forEach(add);
        if (Array.isArray(b.buttons)) return b.buttons.forEach(add);
        const text = sText(b.text ?? b.label ?? b.title);
        if (text) out.push({ text, href: safeHref(b.link ?? b.url ?? b.href) });
    };
    values.forEach(add);
    return out;
}

export type Item = { title: string; subtitle: string; text: string[]; image: string; href?: string; buttons: Button[]; tag: string; icon: string };

const IMAGE_KEYS = ['image', 'img', 'banner', 'background', 'src', 'icon_img'];

/** One card's worth of content from an object of any of the CMS shapes. */
export function item(value: any): Item {
    const v = value && typeof value === 'object' ? value : { title: value };
    const imageKey = IMAGE_KEYS.find((k) => typeof v[k] === 'string' && /\.(png|jpe?g|gif|webp|svg)(\)|\?|$)/i.test(v[k]));
    return {
        title: sText(v.title ?? v.name ?? v.main_title),
        subtitle: sText(v.sub_title ?? v.title_sub ?? (v.name && v.title ? v.title : '')),
        text: paragraphs(v.description, v.description1, v.description2, v.content, v.description_left, v.description_right, Array.isArray(v.contents) ? v.contents.filter((c: unknown) => typeof c === 'string') : null),
        image: imageKey ? assetUrl(v[imageKey]) : '',
        href: safeHref(v.link ?? v.url ?? v.href),
        buttons: buttons(v.button, v.buttons, v.button1, v.button2, typeof v.button_text === 'string' ? { text: v.button_text, link: v.link } : null),
        tag: sText(v.tag),
        icon: typeof v.icon === 'string' ? v.icon : '',
    };
}

/** True when the item has nothing to show. */
export const emptyItem = (i: Item) => !i.title && !i.subtitle && !i.text.length && !i.image && !i.buttons.length && !i.tag;

/** Lists of objects in a section (container1, contents, carousel...), each with its key. */
export function groups(props: Record<string, any>, skip: string[] = []): { key: string; items: Item[] }[] {
    const out: { key: string; items: Item[] }[] = [];
    const visit = (obj: Record<string, any>, depth: number) => {
        for (const [key, value] of Object.entries(obj ?? {})) {
            if (skip.includes(key) || /^(style|nav|tabs|inputs|region|inquirytype|icons|swiper)$/.test(key)) continue;
            if (Array.isArray(value) && value.length && value.every((x) => x && typeof x === 'object' && !Array.isArray(x))) {
                // Carousels hold their cards one level down ({contents: [...]}, {sheets: [...]}, {content: [...]}).
                const inner = value.flatMap((x) => (Array.isArray(x.contents) ? x.contents : Array.isArray(x.sheets) ? x.sheets : Array.isArray(x.content) ? x.content : [x]));
                const items = inner.map(item).filter((i) => !emptyItem(i));
                if (items.length) out.push({ key, items });
            } else if (value && typeof value === 'object' && !Array.isArray(value) && depth < 2) {
                visit(value, depth + 1);
            }
        }
    };
    visit(props, 0);
    return out;
}

/** CSS background colour from bgcolor, bg_color or style.bgcolor (hex or rgb only). */
export function background(props: Record<string, any>): string | undefined {
    const c = props?.bgcolor ?? props?.bg_color ?? props?.style?.bgcolor ?? props?.style?.background;
    return typeof c === 'string' && /^(#[0-9a-f]{3,8}|rgba?\([\d\s.,%]+\))$/i.test(c.trim()) ? c.trim() : undefined;
}

/** An anchor id for in-page links (#home, #study...). */
export function anchor(props: Record<string, any>): string | undefined {
    return typeof props?.id === 'string' && /^[A-Za-z][\w-]*$/.test(props.id) ? props.id : undefined;
}
