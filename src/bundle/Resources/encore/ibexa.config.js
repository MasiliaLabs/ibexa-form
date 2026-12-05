const path = require('path');

// The pages that list and show the submissions of a form in the admin. The script is Ibexa's own: it enables the "Delete" button of a
// table once a line is checked, and Ibexa loads it page by page (it is not in the script of the layout).
module.exports = (Encore) => {
    Encore.addEntry('ibexa-admin-ui-masilia-form-submissions-js', [
        path.resolve('./vendor/ibexa/admin-ui/src/bundle/Resources/public/js/scripts/button.state.toggle.js'),
    ]);
    Encore.addEntry('ibexa-admin-ui-masilia-form-submissions-css', [
        path.resolve(__dirname, '../public/admin/submissions/submissions.scss'),
    ]);

    // The page "Form mails": how the mails of the forms look and what they say, for each site, with the preview of the mail.
    Encore.addEntry('ibexa-admin-ui-masilia-form-mails-react-js', [
        path.resolve(__dirname, '../public/admin/form-mails/index.tsx'),
    ]);
    Encore.addEntry('ibexa-admin-ui-masilia-form-mails-react-css', [
        path.resolve(__dirname, '../public/admin/form-mails/styles/form-mails.scss'),
    ]);
};
