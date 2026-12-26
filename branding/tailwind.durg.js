// DURG-CMS theme, aligned with the DURG-FW kit .46 web GUI (durg-assets/theme/).
// The upstream UI is built from Tailwind's "indigo" and "gray" scales, so re-mapping
// them gives every screen the DURG-FW look without editing views:
//   indigo -> DURG blue   600 #1A5FE0 primary (links, buttons)   400 #5B9BFF dark-theme primary
//                         900 #0B2D5B navy (sidebar, headings)    orange #FF8A00 = accent lines only
//   gray   -> DURG slate  100 #F2F5FA page (DURG-FW content-background), 300 #D0D8E6 borders,
//                         800 #112038 dark panels, 900 #0B1626 dark page (DURG-FW dark theme)
// The grey scale keeps Tailwind's lightness steps, so every text/background pair the
// views use keeps its contrast (checked pair by pair, see branding/BRAND.md).
const durgBlue = {
  50: '#EEF4FE', 100: '#DCE8FD', 200: '#BCD3FB', 300: '#8FB5F8', 400: '#5B9BFF',
  500: '#3277F0', 600: '#1A5FE0', 700: '#154CB4', 800: '#133F8F', 900: '#0B2D5B', 950: '#071C3A',
};
const durgGray = {
  50: '#F8FAFD', 100: '#F2F5FA', 200: '#E3E9F2', 300: '#D0D8E6', 400: '#97A6BE',
  500: '#5F6F8A', 600: '#4A5A73', 700: '#253857', 800: '#112038', 900: '#0B1626', 950: '#07101D',
};
const durgAccent = {
  50: '#FFF5E8', 100: '#FFE6C4', 200: '#FFCC8A', 300: '#FFB14F', 400: '#FF9C24',
  500: '#FF8A00', 600: '#DB7400', 700: '#B35E00', 800: '#8C4A00', 900: '#663600', 950: '#3D2000',
};
// Same font stack as the DURG-FW GUI (overlay-font.scss): Inter, self-hosted.
const durgSans = ['DURGInter', 'Inter', 'Segoe UI', 'Roboto', 'Helvetica Neue', 'Arial', 'sans-serif'];

// DURG-FW shapes (overlay-layout.scss): controls 4 px, panels and dialogs 6 px, flat
// navy-tinted shadows instead of large soft drop shadows.
const durgRadius = { md: '4px', lg: '6px', xl: '6px', '2xl': '8px', '3xl': '10px' };
const durgShadow = {
  sm: '0 1px 2px rgba(11, 45, 91, 0.06)',
  DEFAULT: '0 1px 3px rgba(11, 45, 91, 0.10), 0 1px 2px rgba(11, 45, 91, 0.06)',
  md: '0 2px 6px rgba(11, 45, 91, 0.10)',
  lg: '0 4px 12px rgba(11, 45, 91, 0.10)',
  xl: '0 6px 18px rgba(11, 45, 91, 0.10)',
  '2xl': '0 10px 28px rgba(11, 45, 91, 0.14)',
};

export const durgColors = { indigo: durgBlue, durg: durgBlue, gray: durgGray, accent: durgAccent };

export default function durgBrand(config) {
  const theme = config.theme ?? {};
  const extend = theme.extend ?? {};
  return {
    ...config,
    theme: {
      ...theme,
      extend: {
        ...extend,
        colors: { ...(extend.colors ?? {}), ...durgColors },
        fontFamily: { ...(extend.fontFamily ?? {}), sans: durgSans },
        borderRadius: { ...(extend.borderRadius ?? {}), ...durgRadius },
        boxShadow: { ...(extend.boxShadow ?? {}), ...durgShadow },
      },
    },
  };
}
