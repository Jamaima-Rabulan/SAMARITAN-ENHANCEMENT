import { defineConfig, mergeConfig } from 'vitest/config';
import vite from './vite.config';
export default mergeConfig(vite, defineConfig({ test: { environment: 'jsdom', include: ['tests/ui/**/*.test.jsx'], setupFiles: ['tests/ui/setup.js'], restoreMocks: true } }));
