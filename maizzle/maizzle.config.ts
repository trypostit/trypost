import { defineConfig } from '@maizzle/framework';

export default defineConfig({
  content: ['templates/**/*.vue'],
  output: {
    path: '../resources/views/mail',
    extension: 'blade.php',
  },
  static: {
    source: ['images/**/*.*'],
    destination: '../../../public/images/emails',
  },
  html: {
    format: true,
  },
  // Tailwind 4 shortens #ffffff, and some email clients only read six digits.
  replaceStrings: {
    '#fff(?![0-9a-f])': '#ffffff',
  },
});
