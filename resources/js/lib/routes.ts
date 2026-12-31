/**
 * The addresses of the app's routes, by the name Laravel gives them.
 * `tests/Feature/Web/ClientRoutesTest.php` fails when one of these differs
 * from the real route, so a renamed route cannot leave a dead link here.
 */
const routes = {
    // Marketing and legal pages. Blade renders these: link to them with a plain <a>.
    'home': '/',
    'pricing': '/pricing',
    'privacy': '/privacy',
    'terms': '/terms-of-service',
    'shops': '/shops',

    // Signing in and out.
    'login': '/login',
    'logout': '/logout',
    'register': '/register',
    'login.store': '/login',
    'register.store': '/register',
    'password.request': '/forgot-password',
    'password.email': '/forgot-password',
    'password.update': '/reset-password',
    'password.confirm.store': '/user/confirm-password',
    'verification.send': '/email/verification-notification',
    'two-factor.login.store': '/two-factor-challenge',
    'passkey.login-options': '/passkeys/login/options',
    'passkey.login': '/passkeys/login',
    'passkey.confirm-options': '/passkeys/confirm/options',
    'passkey.confirm': '/passkeys/confirm',
    'social.redirect': '/auth/{provider}/redirect',
    'invitation.redeem': '/invite/{token}',

    // The layout.
    'app.search': '/app/search',
    'app.search.empty': '/app/search/empty',
    'app.alerts.read': '/app/alerts/{notification}/read',
    'app.alerts.read-all': '/app/alerts/read',
    'app.shopping-list.items.store': '/app/shopping-list/{product}',
    'app.shopping-list.items.update': '/app/shopping-list/{product}',
    'app.shopping-list.items.destroy': '/app/shopping-list/{product}',
    'app.ai-offer.shown': '/app/ai-offer/shown',
    'app.ai-offer.accept': '/app/ai-offer',
    'app.ai-prompts.switch-on': '/app/ai-prompts/{place}/switch-on',
    'app.ai-prompts.dismiss': '/app/ai-prompts/{place}/dismiss',
    'profile.timezone.auto-detect': '/profile/timezone/auto-detect',

    // Dashboard.
    'app.dashboard': '/app',
    'app.tracking-ideas.hide': '/app/tracking-ideas',
    'app.tracking-ideas.update': '/app/tracking-ideas/{idea}',
    'app.tracking-ideas.destroy': '/app/tracking-ideas/{idea}',
    'app.products.category.update': '/app/products/{product}/category',
    'app.products.category.destroy': '/app/products/{product}/category',
    'app.products.category.accept': '/app/products/{product}/category/accept',

    // Products.
    'app.products.index': '/app/products',
    'app.products.create': '/app/products/create',
    'app.products.show': '/app/products/{product}',
    'app.products.store': '/app/products',
    'app.products.store-manual': '/app/products/manual',
    'app.products.details.update': '/app/products/{product}/details',
    'app.products.discovery.store': '/app/products/{product}/discovery',
    'app.products.alert.update': '/app/products/{product}/alert',
    'app.products.alert-suggestion': '/app/products/{product}/alert-suggestion',
    'app.name-search': '/app/name-search',
    'app.name-search.web': '/app/name-search/web',
    'app.products.edit': '/app/products/{product}/edit',
    'app.products.update': '/app/products/{product}',
    'app.products.destroy': '/app/products/{product}',
    'app.products.card-details': '/app/products/{product}/card-details',
    'app.products.price-changes': '/app/products/{product}/price-changes',
    'app.products.tracking': '/app/products/{product}/tracking',
    'app.products.share-link.store': '/app/products/{product}/share-link',
    'app.products.share-link.update': '/app/products/{product}/share-link',
    'app.products.share-link.destroy': '/app/products/{product}/share-link',
    'app.products.gtin-warning.destroy': '/app/products/{product}/gtin-warning',
    'app.products.shops.url': '/app/products/{product}/shops/{shop}/url',
    'app.products.shops.pack-size': '/app/products/{product}/shops/{shop}/pack-size',
    'app.products.shops.notes': '/app/products/{product}/shops/{shop}/notes',
    'app.products.shops.destroy': '/app/products/{product}/shops/{shop}',
    'app.products.category-suggestion.store': '/app/products/{product}/category-suggestion',
    'app.products.category-suggestion.accept': '/app/products/{product}/category-suggestion/accept',
    'app.products.category-suggestion.decline': '/app/products/{product}/category-suggestion/decline',

    // Shops and suggestions.
    'app.shop-probe': '/app/shop-probe',
    'app.products.shops.store': '/app/products/{product}/shops',
    'app.products.shops.keep-link': '/app/products/{product}/shops/link',
    'app.products.suggestions.keep-link': '/app/products/{product}/suggestions/link',
    'app.products.suggestions.dismiss': '/app/products/{product}/suggestions/dismiss',
    'app.products.findings.dismiss': '/app/products/{product}/findings/{finding}/dismiss',
    'app.shop-review': '/app/shop-review',
    'app.shop-review.product': '/app/shop-review/{product}',
    'app.hidden-shops.store': '/app/hidden-shops',
    'app.hidden-shops.destroy': '/app/hidden-shops',

    // Billing, support and the other pages.
    'app.billing': '/app/billing',
    'app.pro': '/app/pro',
    'app.connections': '/app/connections',
    'app.connections.destroy': '/app/connections/{token}',
    'app.support': '/app/support',
    'app.support.store': '/app/support',
    'app.changelog': '/app/changelog',
    'app.stats': '/app/stats',
    'app.shopping-list': '/app/shopping-list',
    'app.shopping-list.clear-crossed-off': '/app/shopping-list/crossed-off',

    // Settings.
    'profile.edit': '/settings/profile',
    'notifications.edit': '/settings/notifications',
    'product-features.edit': '/settings/product-features',
    'appearance.edit': '/settings/appearance',
    'security.edit': '/settings/security',
    'profile.update': '/settings/profile',
    'profile.destroy': '/settings/profile',
    'profile.verification': '/settings/profile/verification',
    'profile.regional': '/settings/profile/regional',
    'profile.usage-tracking': '/settings/profile/usage-tracking',
    'notifications.update': '/settings/notifications',
    'notifications.test': '/settings/notifications/test',
    'push.subscribe': '/push/subscribe',
    'product-features.update': '/settings/product-features',
    'security.password': '/settings/security/password',
    'security.sign-out-everywhere': '/settings/security/sign-out-everywhere',
    'two-factor.enable': '/user/two-factor-authentication',
    'two-factor.disable': '/user/two-factor-authentication',
    'two-factor.confirm': '/user/confirmed-two-factor-authentication',
    'two-factor.qr-code': '/user/two-factor-qr-code',
    'two-factor.secret-key': '/user/two-factor-secret-key',
    'two-factor.recovery-codes': '/user/two-factor-recovery-codes',
    'two-factor.regenerate-recovery-codes': '/user/two-factor-recovery-codes',
    'passkey.registration-options': '/user/passkeys/options',
    'passkey.store': '/user/passkeys',
    'passkey.destroy': '/user/passkeys/{passkey}',
} as const;

export type RouteName = keyof typeof routes;

type ParameterNames<Path extends string> = Path extends `${string}{${infer Name}}${infer Rest}` ? Name | ParameterNames<Rest> : never;

type RouteParameters<Name extends RouteName> = [ParameterNames<(typeof routes)[Name]>] extends [never]
    ? Record<never, never>
    : Record<ParameterNames<(typeof routes)[Name]>, string | number>;

type QueryValue = string | number | boolean | null | undefined | string[];

/** `route('app.products.show', { product: id })`; the second object becomes the query string. */
export function route<Name extends RouteName>(
    name: Name,
    ...[parameters, query]: [ParameterNames<(typeof routes)[Name]>] extends [never]
        ? [parameters?: Record<never, never>, query?: Record<string, QueryValue>]
        : [parameters: RouteParameters<Name>, query?: Record<string, QueryValue>]
): string {
    const values = (parameters ?? {}) as Record<string, string | number>;
    const path = routes[name].replace(/\{(\w+)\}/g, (_, key: string) => encodeURIComponent(String(values[key])));

    return path + queryString(query ?? {});
}

/** Leaves out what is empty, so an address carries only what was chosen. */
export function queryString(query: Record<string, QueryValue>): string {
    const search = new URLSearchParams();

    for (const [key, value] of Object.entries(query)) {
        if (value === null || value === undefined || value === '' || value === false) {
            continue;
        }

        if (Array.isArray(value)) {
            value.forEach((item) => search.append(`${key}[]`, item));
        } else {
            search.set(key, value === true ? '1' : String(value));
        }
    }

    const text = search.toString();

    return text === '' ? '' : `?${text}`;
}
