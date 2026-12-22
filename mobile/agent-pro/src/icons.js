import React from 'react';
import Svg, { Path } from 'react-native-svg';

const d = {
  menu: 'M4 7h16M4 12h10M4 17h16', plus: 'M12 5v14M5 12h14', send: 'M12 19V5M6 11l6-6 6 6', close: 'M6 6l12 12M18 6L6 18', bin: 'M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13',
  mic: 'M12 3a3 3 0 0 0-3 3v5a3 3 0 0 0 6 0V6a3 3 0 0 0-3-3zM5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21', wave: 'M4 10v4M8 6v12M12 3v18M16 7v10M20 10v4',
  settings: 'M4 8h9M19 8h1M4 16h1M11 16h9M16 5.5v5M8 13.5v5', open: 'M8 5h11v11M19 5L6 18',
};
export const Icon = ({ name, size = 22, color = '#101820', width = 2 }) => (
  <Svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth={width} strokeLinecap="round" strokeLinejoin="round"><Path d={d[name]} /></Svg>
);
