import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import type { ResolvedComponent } from '@inertiajs/react';

createInertiaApp({
    resolve: (name) => {
        const pages = import.meta.glob<{ default: ResolvedComponent }>('./pages/**/*.tsx');
        return pages[`./pages/${name}.tsx`]().then((page) => page.default);
    },
    setup(options) {
        if (options.el === null) {
            throw new Error('Unable to mount the election application.');
        }

        createRoot(options.el).render(<options.App {...options.props} />);
    },
});
