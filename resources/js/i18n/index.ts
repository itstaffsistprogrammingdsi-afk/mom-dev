import { createI18n } from 'vue-i18n';
import id from './locales/id.json';
import quickNotesId from './locales/quickNotes.id.json';

export type Locale = 'id' | 'en';

type Messages = Record<string, unknown>;

export const supportedLocales: Locale[] = ['id', 'en'];

const baseMessages = { ...id, quickNotes: quickNotesId };
type MessageSchema = typeof baseMessages;

const messages: Record<Locale, MessageSchema> = {
    id: baseMessages,
    en: baseMessages,
};

function detectLocale(): Locale {
    const documentLocale = document.documentElement.lang.slice(0, 2);

    if (documentLocale === 'en') {
        return 'en';
    }

    const stored = window.localStorage.getItem('locale');

    if (stored === 'en' || stored === 'id') {
        return stored;
    }

    return navigator.language.toLowerCase().startsWith('en') ? 'en' : 'id';
}

const initialLocale = detectLocale();

export const i18n = createI18n({
    legacy: false,
    locale: initialLocale,
    fallbackLocale: 'id',
    messages,
});

let englishMessages: Messages | null = null;
let englishLoading: Promise<void> | null = null;

function loadEnglish(): Promise<void> {
    if (englishMessages) {
        return Promise.resolve();
    }

    englishLoading ??= Promise.all([import('./locales/en.json'), import('./locales/quickNotes.en.json')])
        .then(([en, quickNotesEn]) => {
            englishMessages = {
                ...(en.default as Messages),
                quickNotes: quickNotesEn.default,
            };

            i18n.global.setLocaleMessage('en', englishMessages as MessageSchema);
        })
        .finally(() => {
            englishLoading = null;
        });

    return englishLoading;
}

export const i18nReady = initialLocale === 'en' ? loadEnglish() : Promise.resolve();

export function currentLocale(): Locale {
    return i18n.global.locale.value as Locale;
}

export async function setLocale(locale: Locale): Promise<void> {
    if (locale === 'en') {
        await loadEnglish();
    }

    i18n.global.locale.value = locale;
    document.documentElement.lang = locale;
    window.localStorage.setItem('locale', locale);
    document.cookie = `locale=${locale}; path=/; max-age=31536000; SameSite=Lax`;
}

export function translate(key: string, params?: Record<string, unknown>): string {
    return params ? i18n.global.t(key, params) : i18n.global.t(key);
}
