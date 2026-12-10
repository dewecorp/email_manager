/** @type {import('tailwindcss').Config} */
module.exports = {
    darkMode: 'class',
    content: [
        './resources/views/**/*.php',
        './public/assets/js/**/*.js',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', 'ui-sans-serif', 'system-ui', 'Segoe UI', 'sans-serif'],
            },
            colors: {
                brand: {
                    50: '#e8f0fe',
                    100: '#d2e3fc',
                    200: '#aecbfa',
                    300: '#8ab4f8',
                    400: '#669df6',
                    500: '#4285f4',
                    600: '#1a73e8',
                    700: '#1765cc',
                    800: '#185abc',
                    900: '#174ea6',
                },
                gmail: {
                    surface: '#f6f8fc',
                    border: '#e4e7ee',
                    ink: '#202124',
                    muted: '#5f6368',
                    blue: '#1a73e8',
                    red: '#ea4335',
                    yellow: '#fbbc04',
                    green: '#34a853',
                },
            },
            boxShadow: {
                gmail: '0 1px 2px rgba(60,64,67,.06), 0 2px 8px rgba(60,64,67,.05)',
                'gmail-hover': '0 1px 2px rgba(60,64,67,.08), 0 8px 22px rgba(60,64,67,.09)',
            },
        },
    },
    plugins: [],
};
