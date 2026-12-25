import './bootstrap';
import './analytics';

import.meta.glob([
    '../images/**',
], { eager: true, query: '?url', import: 'default' });