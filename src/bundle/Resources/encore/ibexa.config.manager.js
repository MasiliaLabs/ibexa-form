const path = require('path');

// The builder of the forms is added to the scripts and the styles of the edit page of a content, as the field of the matrix does; the
// preview of a form (one step at a time, a switcher) to those of the view of a content.
module.exports = (ibexaConfig, ibexaConfigManager) => {
    ibexaConfigManager.add({
        ibexaConfig,
        entryName: 'ibexa-admin-ui-content-edit-parts-js',
        newItems: [path.resolve(__dirname, '../public/admin/form-builder/index.tsx')],
    });

    ibexaConfigManager.add({
        ibexaConfig,
        entryName: 'ibexa-admin-ui-content-edit-parts-css',
        newItems: [path.resolve(__dirname, '../public/admin/form-builder/styles/form-builder.scss')],
    });

    ibexaConfigManager.add({
        ibexaConfig,
        entryName: 'ibexa-admin-ui-location-view-js',
        newItems: [path.resolve(__dirname, '../public/admin/form-preview/index.ts')],
    });

    ibexaConfigManager.add({
        ibexaConfig,
        entryName: 'ibexa-admin-ui-location-view-css',
        newItems: [path.resolve(__dirname, '../public/admin/form-preview/form-preview.scss')],
    });
};
