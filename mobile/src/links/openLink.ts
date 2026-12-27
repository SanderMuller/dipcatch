import { openBrowserAsync } from 'expo-web-browser';
import { Alert, Linking } from 'react-native';
import { config } from '../config';
import { language, t } from '../i18n';

/** Outside the app, so the shop's own app can take the link. */
export async function openLink(url: string, failure: string = t('shops.openFailed')): Promise<void> {
    try {
        await Linking.openURL(url);
    } catch {
        Alert.alert(t('state.failed'), failure);
    }
}

/** A page of the website on top of the app. With `view=app` it shows no menu and no prices. */
export async function openPage(path: 'privacy' | 'terms-of-service'): Promise<void> {
    try {
        await openBrowserAsync(`${config.apiUrl}/${path}?view=app${language.get() === 'nl' ? '&lang=nl' : ''}`);
    } catch {
        Alert.alert(t('state.failed'), t('shops.openFailed'));
    }
}
