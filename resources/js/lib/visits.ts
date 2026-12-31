/**
 * For a small change in a list, where the next one may follow at once. A visit
 * normally cancels the one before it, and with it a change still on its way.
 */
export const besideOthers = { async: true, showProgress: true } as const;
