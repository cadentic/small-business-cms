export type Name = string;

export interface OwnSection {
    uid: Name;
    key?: string;
    type: string;
    props: Record<string, unknown> | unknown[];
    copied_from?: Name;
}

export interface LinkedSection {
    uid: Name;
    key?: string;
    ref: Name;
}

/** A linked section after the API filled it in from the library. */
export interface ResolvedSection extends OwnSection {
    ref?: Name;
    missing?: boolean;
}

export type PageSection = OwnSection | LinkedSection;

export interface FaqEntry {
    question: string;
    answer: string;
}

export interface PageSeo {
    title?: string;
    description?: string;
    image?: string;
    canonical?: string;
    noindex?: boolean;
    faq?: FaqEntry[];
}

/** draft: never published; published: the live copy matches; changed: published, with edits not yet live. */
export type PageStatus = 'published' | 'draft' | 'changed';

export interface Page<S = PageSection> {
    template: Name;
    name: Name;
    title: string;
    status?: PageStatus;
    seo?: PageSeo;
    sections: S[];
    /** Raised on every save of the working copy; a save naming an older one is refused. */
    revision?: number;
    updated_at?: string;
    updated_by?: string | null;
    published_at?: string;
    published_by?: string | null;
}

export interface PageSummary {
    template: Name;
    name: Name;
    title: string;
    status: PageStatus;
    revision?: number;
    updated_at?: string | null;
    updated_by?: string | null;
    published_at?: string | null;
}

/** One published version of a page, kept for restoring. */
export interface PageVersion {
    id: string;
    title: string;
    revision: number | null;
    published_at: string | null;
    published_by: string | null;
    sections: number;
}

export interface SharedSection {
    id: Name;
    name: string;
    type: string;
    props: Record<string, unknown> | unknown[];
    updated_at?: string;
}

export interface Template {
    id: Name;
    name: string;
    sections: PageSection[];
}

export type MenuLink = { type: 'page'; template: Name; name: Name } | { type: 'url'; url: string };

export interface MenuItem {
    uid: string;
    label: string;
    icon?: string;
    link: MenuLink;
    children: MenuItem[];
    /** Added by the API when reading a menu for display. */
    url?: string;
    missing_page?: boolean;
}

export interface Menu {
    id: Name;
    name: string;
    items: MenuItem[];
    updated_at?: string;
}

export interface Site {
    name: string;
    url: string;
    description: string;
    image: string | null;
    locale: string;
    twitter: string | null;
    organization: { name: string; logo: string | null; same_as: string[] };
    llms: { summary: string };
}

export declare const NAME: RegExp;
export declare const TYPE: RegExp;
export declare const PAGE_ROUTES: Record<string, string>;
export declare const HOME: { template: Name; name: Name };
export declare function pagePath(template: Name, name: Name): string | null;
export declare function pageFromPath(path: string): { template: Name; name: Name } | null;
export declare function linkHref(link: MenuLink | undefined): string;
export declare function isSafeHref(url: string): boolean;
export declare function checkPage(page: unknown): string[];
export declare function checkSections(sections: unknown): string[];
export declare function checkMenu(menu: unknown): string[];
export declare function sectionText(props: unknown, out?: string[]): string[];

/** Text with hidden characters, HTML comments and control characters removed. */
export function visibleText(text: unknown): string;
