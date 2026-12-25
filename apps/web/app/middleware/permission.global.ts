/**
 * Pages say what they need with definePageMeta({ permission: 'pages.edit' }) (or a list,
 * any of which will do). Visitors who aren't signed in go to the sign-in page; signed-in
 * people without the permission get a 403. Laravel checks every request again on its side.
 */
export default defineNuxtRouteMiddleware(async (to) => {
    const needed = to.meta.permission as string | string[] | undefined;
    if (!needed) return;

    const { me, can } = await useMe();

    if (!me.value?.role) {
        return navigateTo({ path: '/login', query: { next: to.fullPath } });
    }
    if (!can(needed)) {
        return abortNavigation(createError({ statusCode: 403, statusMessage: 'You don\'t have access to this screen.' }));
    }

    // Invoices are shared with customers; staff see them inside the admin screens.
    if (me.value.staff && to.path.startsWith('/invoices')) {
        setPageLayout('builder');
    }
});
