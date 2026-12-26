import type { Texts } from './index';

export const nl: Texts = {
    'action.tryAgain': 'Probeer opnieuw',
    'action.cancel': 'Annuleren',

    'state.loading': 'Laden',
    'state.failed': 'Dat lukte niet',
    'state.crashed': 'Er ging iets mis in de app',
    'state.crashedText': 'We hebben een melding gekregen. Probeer het opnieuw of start de app opnieuw.',

    'stale.offline': 'Offline.',
    'stale.prices': 'Prijzen van :time.',
    'stale.details': 'Bewaard op :time.',

    'error.offline': 'Geen verbinding met DipCatch. Controleer je internet en probeer het opnieuw.',
    'error.server_error': 'DipCatch heeft een storing. Probeer het later opnieuw.',
    'error.unauthenticated': 'Je bent uitgelogd. Log opnieuw in.',
    'error.missing_scope': 'Deze aanmelding werkt niet meer. Log uit en weer in.',
    'error.verify_email': 'Bevestig eerst je e-mailadres. Open de link in de e-mail die we je stuurden.',
    'error.plan_limit': 'Je zit aan de limiet van je abonnement.',

    'signIn.title': 'Weet wanneer de prijs zakt',
    'signIn.text': 'Bewaar een product van elke winkel. DipCatch controleert de prijs en laat het je weten als die zakt.',
    'signIn.button': 'Log in of maak een account',
    'signIn.newAccount': 'Net een account gemaakt? Open de link in de e-mail en log daarna hier in.',
    'signIn.ended': 'Je bent uitgelogd. Log opnieuw in.',
    'signIn.refused': 'Je bent niet ingelogd. Probeer het opnieuw.',
    'signIn.failed': 'De inlogpagina kon niet worden geopend. Probeer het opnieuw.',
    'signIn.finishing': 'Je wordt ingelogd',

    'tab.products': 'Producten',
    'tab.shoppingList': 'Boodschappenlijst',
    'tab.alerts': 'Meldingen',
    'tab.account': 'Account',

    'screen.notReady': 'Dit scherm is nog niet klaar.',

    'account.plan': 'Abonnement',
    'account.free': 'Gratis',
    'account.pro': 'Pro',
    'account.products': 'Producten',
    'account.productsOf': ':used van :max',
    'account.version': 'Versie :version',
    'account.signOut': 'Uitloggen',
    'account.signOutQuestion': 'Uitloggen bij DipCatch op deze telefoon?',

    'update.title': 'Werk de app bij',
    'update.text': 'Deze versie van DipCatch werkt niet meer. Haal de nieuwe op in Google Play.',
    'update.button': 'Open Google Play',
};
