import { Redirect } from 'expo-router';

/** A link to a screen that this version of the app does not have. */
export default function NotFound() {
    return <Redirect href="/" />;
}
