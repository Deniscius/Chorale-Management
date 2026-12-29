import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

// Palette des badges : les couleurs sont composées dynamiquement dans les
// composants (badges d'enum, pastilles de saison), le scanner JIT ne peut donc
// pas les voir. On liste uniquement les classes réellement produites : une
// safelist par motif générerait aussi toutes les variantes d'opacité
// (bg-…-100/0, /5, …), soit plusieurs milliers de règles inutiles.
const palette = [
    'gray', 'green', 'amber', 'red', 'blue', 'indigo', 'purple', 'pink', 'rose',
    'sky', 'orange', 'teal', 'lime', 'violet', 'emerald', 'cyan', 'slate', 'bronze',
];

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './app/**/*.php',
    ],

    safelist: palette.flatMap((color) => [
        `bg-${color}-100`,
        `text-${color}-800`,
        `bg-${color}-500`,
    ]),

    theme: {
        extend: {
            colors: {
                choir: {50:'#eef8f8',100:'#dcf0f0',200:'#b7dfe1',300:'#82c5c9',400:'#46a3aa',500:'#168a94',600:'#0e7c86',700:'#0b757f',800:'#0a6f78',900:'#07565e',950:'#053f45'},
                // Corail : un seul repère fort par écran, toujours avec un texte foncé.
                coral: '#ff8a70',
                // Voix de basse, sans rapport avec un statut.
                bronze: {100:'#eee3d3',500:'#9a6b35',800:'#5f421c'},
                slate: {50:'#f5fbfb',100:'#e8f1f1',200:'#d0dddd',300:'#b3c5c5',400:'#647676',500:'#5b6d6d',600:'#4e6061',700:'#3d4f50',800:'#273b3d',900:'#14292c',950:'#0b1b1d'},
            },
            boxShadow: {sm:'0 1px 2px rgb(20 41 44 / .035)'},
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
                display: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
