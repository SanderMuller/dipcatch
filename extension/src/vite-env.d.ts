declare module '*.css?inline' {
    const css: string;
    export default css;
}

interface ImportMetaEnv {
    readonly WXT_DIPCATCH_URL?: string;
    readonly WXT_DIPCATCH_CLIENT_ID?: string;
}
