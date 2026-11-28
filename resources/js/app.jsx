import React from 'react';
import { createRoot } from 'react-dom/client';
import DesktopOS from './DesktopOS';

const rootEl = document.getElementById('laundry-desktop-root');
if (rootEl) {
    const mode = rootEl.getAttribute('data-mode') || 'demo';
    createRoot(rootEl).render(<DesktopOS mode={mode} />);
}
