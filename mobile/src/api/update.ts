import { createStore } from '../store';

/** True once the server said that it no longer serves this version of the app. */
export const updateRequired = createStore(false);
