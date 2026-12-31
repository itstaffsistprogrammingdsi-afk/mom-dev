import CommandPalette from '@/components/CommandPalette.vue';
import MobileFab from '@/components/MobileFab.vue';
import MobileMoreSheet from '@/components/MobileMoreSheet.vue';
import { config, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const pageState = vi.hoisted(() => ({
    url: '/dashboard',
    props: {} as Record<string, any>,
}));

const routerMock = vi.hoisted(() => ({
    visit: vi.fn(),
    put: vi.fn(),
}));

vi.mock('@inertiajs/vue3', async () => {
    const { defineComponent, h } = await import('vue');

    return {
        usePage: () => pageState,
        router: routerMock,
        Link: defineComponent({
            inheritAttrs: false,
            props: { href: { type: String, required: true } },
            setup(props, { slots, attrs }) {
                return () => h('a', { ...attrs, href: props.href }, slots.default?.());
            },
        }),
    };
});

vi.mock('vue-i18n', () => ({
    useI18n: () => ({ t: (key: string) => key, locale: 'id' }),
}));

vi.mock('@/i18n', () => ({
    setLocale: vi.fn(),
    supportedLocales: ['id', 'en'],
}));

vi.mock('@/composables/useAppearance', () => ({
    useAppearance: () => ({ appearance: 'light', updateAppearance: vi.fn() }),
}));

vi.mock('@/components/ui/sheet', async () => {
    const { defineComponent, h } = await import('vue');
    const stub = () =>
        defineComponent({
            inheritAttrs: false,
            setup(_, { slots }) {
                return () => h('div', slots.default?.());
            },
        });

    return {
        Sheet: stub(),
        SheetContent: stub(),
        SheetDescription: stub(),
        SheetHeader: stub(),
        SheetTitle: stub(),
    };
});

vi.mock('@/components/ui/dialog', async () => {
    const { defineComponent, h } = await import('vue');
    const stub = () =>
        defineComponent({
            inheritAttrs: false,
            setup(_, { slots }) {
                return () => h('div', slots.default?.());
            },
        });

    return {
        Dialog: stub(),
        DialogContent: stub(),
        DialogDescription: stub(),
        DialogTitle: stub(),
    };
});

interface TestUser {
    permissions: string[];
    is_super_admin?: boolean;
    is_admin?: boolean;
    can_write_minutes?: boolean;
}

function setPage(url: string, user: TestUser) {
    pageState.url = url;
    pageState.props = {
        auth: {
            user: {
                name: 'Test User',
                role_label: 'Admin',
                division: null,
                is_super_admin: false,
                is_admin: false,
                can_write_minutes: false,
                ...user,
            },
        },
        notifications: { unread: 0 },
    };
}

function linkHrefs(wrapper: ReturnType<typeof mount>): string[] {
    return wrapper.findAll('a').map((link) => link.attributes('href') ?? '');
}

const routeStub = (name: string) => `/${name}`;

beforeEach(() => {
    routerMock.visit.mockClear();
    routerMock.put.mockClear();
    vi.stubGlobal('route', routeStub);
    config.global.mocks = { route: routeStub };
});

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('MobileMoreSheet admin navigation', () => {
    it('hides all admin links when user has no admin permissions', () => {
        setPage('/dashboard', { permissions: [], is_admin: true });
        const wrapper = mount(MobileMoreSheet, { props: { open: true } });
        const hrefs = linkHrefs(wrapper);

        expect(hrefs).not.toContain('/admin.branches.index');
        expect(hrefs).not.toContain('/admin.users.index');
        expect(hrefs).not.toContain('/admin.roles.index');
        expect(hrefs).not.toContain('/admin.system-logs.index');
        expect(wrapper.text()).not.toContain('nav.administration');
    });

    it('shows admin links according to permission and super admin rule', () => {
        setPage('/dashboard', {
            permissions: ['admin.manage', 'admin.roles'],
            is_admin: true,
            is_super_admin: true,
        });
        const wrapper = mount(MobileMoreSheet, { props: { open: true } });
        const hrefs = linkHrefs(wrapper);

        expect(hrefs).toEqual(
            expect.arrayContaining([
                '/admin.branches.index',
                '/admin.locations.index',
                '/admin.divisions.index',
                '/admin.users.index',
                '/admin.topics.index',
                '/admin.templates.index',
                '/admin.roles.index',
            ]),
        );
        expect(hrefs).not.toContain('/admin.system-logs.index');
    });
});

describe('MobileFab create permissions', () => {
    it('hides quick note action when user lacks quick_notes.create', () => {
        setPage('/dashboard', { permissions: [], can_write_minutes: true });
        const wrapper = mount(MobileFab);
        const hrefs = linkHrefs(wrapper);

        expect(wrapper.find('button').exists()).toBe(true);
        expect(hrefs).toContain('/meetings.create');
        expect(hrefs).not.toContain('/quick-notes.create');
    });

    it('hides the fab on dashboard when user cannot create anything', () => {
        setPage('/dashboard', { permissions: [], can_write_minutes: false });
        const wrapper = mount(MobileFab);

        expect(wrapper.find('button').exists()).toBe(false);
    });

    it('hides the fab on quick notes page without quick_notes.create', () => {
        setPage('/quick-notes', { permissions: [], can_write_minutes: false });
        const wrapper = mount(MobileFab);

        expect(wrapper.find('button').exists()).toBe(false);
    });

    it('opens quick note create from quick notes page with permission', async () => {
        setPage('/quick-notes', { permissions: ['quick_notes.create'], can_write_minutes: false });
        const wrapper = mount(MobileFab);
        const button = wrapper.find('button');

        expect(button.exists()).toBe(true);
        await button.trigger('click');

        expect(routerMock.visit).toHaveBeenCalledWith('/quick-notes.create');
    });
});

describe('CommandPalette quick note action', () => {
    it('does not offer quick note without permission', () => {
        setPage('/dashboard', { permissions: [] });
        const wrapper = mount(CommandPalette, { props: { open: true } });

        expect(wrapper.findAll('button').some((button) => button.text().includes('nav.quickNotes'))).toBe(false);
    });

    it('offers quick note with permission and navigates', async () => {
        setPage('/dashboard', { permissions: ['quick_notes.create'] });
        const wrapper = mount(CommandPalette, { props: { open: true } });
        const button = wrapper.findAll('button').find((item) => item.text().includes('nav.quickNotes'));

        expect(button).toBeTruthy();
        await button!.trigger('click');

        expect(routerMock.visit).toHaveBeenCalledWith('/quick-notes');
    });
});
