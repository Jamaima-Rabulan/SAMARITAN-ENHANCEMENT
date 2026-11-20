/** @type {import('tailwindcss').Config} */
export default {
  content: ['./index.html', './src/**/*.{js,jsx}'],
  theme: {
    extend: {
      colors: {
        ink: { DEFAULT: '#0E1B2C', 2: '#1B2B40', 3: '#33445C' },
        ivory: { DEFAULT: '#F7F4EE', 2: '#EFEAE0', 3: '#E3DCCD' },
        brass: { DEFAULT: '#B08D57', 2: '#8C6C3D', soft: '#F1E7D6' },
        sage: { DEFAULT: '#2F6F6A', 2: '#245652', soft: '#DCEBE8' },
        rust: { DEFAULT: '#A8432F', soft: '#F6E1DB' },
      },
      fontFamily: {
        display: ['Fraunces', 'Georgia', 'serif'],
        sans: ['"IBM Plex Sans"', 'system-ui', 'sans-serif'],
        mono: ['"IBM Plex Mono"', 'monospace'],
      },
      keyframes: {
        rise: { '0%': { opacity: 0, transform: 'translateY(10px)' }, '100%': { opacity: 1, transform: 'none' } },
        blink: { '0%,100%': { opacity: 0.2 }, '50%': { opacity: 1 } },
        fade: { '0%': { opacity: 0 }, '100%': { opacity: 1 } },
        slide: { '0%': { transform: 'translateX(40px)', opacity: 0 }, '100%': { transform: 'none', opacity: 1 } },
      },
      animation: { rise: 'rise .5s cubic-bezier(.2,.7,.2,1) both', blink: 'blink 1.2s infinite', fade: 'fade .2s ease-out both', slide: 'slide .3s cubic-bezier(.2,.7,.2,1) both' },
    },
  },
  plugins: [],
};
