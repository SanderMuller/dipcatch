/** What `AuthPages` sends to the pages for signing in and up. */

export type SocialProvider = { value: string; label: string };

export type AuthPageProps = {
    status: string | null;
};
