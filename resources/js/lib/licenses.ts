/** Droits d'auteur d'une ressource (B5). Les textes sont traduits à l'affichage. */
export const LICENSES = {
    own: 'Création personnelle',
    permission: 'Utilisée avec autorisation',
    cc_by: 'Creative Commons BY',
    cc_by_sa: 'Creative Commons BY-SA',
    public_domain: 'Domaine public',
} as const;
export type License = keyof typeof LICENSES;

/** Ces licences obligent à citer l'auteur. */
export const mustCredit = (license: License) => ['permission', 'cc_by', 'cc_by_sa'].includes(license);
