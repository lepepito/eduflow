import type { Extensions } from '@tiptap/core';
import Image from '@tiptap/extension-image';
import Mathematics from '@tiptap/extension-mathematics';
import Youtube from '@tiptap/extension-youtube';
import StarterKit from '@tiptap/starter-kit';

/**
 * Le même jeu de blocs sert à l'éditeur et à la lecture. Le contenu est enregistré en JSON :
 * un bloc inconnu n'existe pas pour l'éditeur, aucun HTML venu d'un auteur n'est donc injecté (§8).
 */
export function lessonExtensions(
    options: { onMathClick?: (latex: string, position: number, isBlock: boolean) => void } = {},
): Extensions {
    return [
        StarterKit.configure({
            heading: { levels: [2, 3] },
            link: {
                openOnClick: false,
                protocols: ['http', 'https', 'mailto'],
                HTMLAttributes: { rel: 'noopener noreferrer nofollow', target: '_blank' },
            },
        }),
        Image.configure({ allowBase64: false }),
        Youtube.configure({ nocookie: true, modestBranding: true }),
        Mathematics.configure({
            katexOptions: { throwOnError: false },
            inlineOptions: options.onMathClick
                ? { onClick: (node, position) => options.onMathClick!(node.attrs.latex, position, false) }
                : {},
            blockOptions: options.onMathClick
                ? { onClick: (node, position) => options.onMathClick!(node.attrs.latex, position, true) }
                : {},
        }),
    ];
}
