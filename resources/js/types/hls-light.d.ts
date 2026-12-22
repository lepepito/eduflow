/** La version légère de hls.js n'a pas ses propres types : ce sont ceux de la version complète. */
declare module 'hls.js/light' {
    export { default } from 'hls.js';
    export * from 'hls.js';
}
