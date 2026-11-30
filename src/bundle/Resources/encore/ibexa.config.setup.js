const path = require('path');

// The drag and drop library of the builder. A package installed by a link (while it is developed) has its sources outside of the
// project, where webpack and TypeScript do not look for what they import: the aliases point at the project's own modules, at their
// `dist` folder (the script, and the types next to it). Ibexa writes the aliases in the `tsconfig.json` too (`yarn ibexa-generate-tsconfig`).
module.exports = (Encore) => {
    const modules = path.resolve(process.cwd(), 'node_modules/@dnd-kit');

    Encore.addAliases({
        '@dnd-kit/core': path.join(modules, 'core/dist'),
        '@dnd-kit/sortable': path.join(modules, 'sortable/dist'),
        '@dnd-kit/utilities': path.join(modules, 'utilities/dist'),
    });
};
