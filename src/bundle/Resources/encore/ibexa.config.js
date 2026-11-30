const path = require('path');

module.exports = (Encore) => {
    Encore.addEntry('ibexa-admin-ui-masilia-mailer-react-js', [
        path.resolve(__dirname, '../public/admin/mailer/index.tsx'),
    ]);
    Encore.addEntry('ibexa-admin-ui-masilia-mailer-react-css', [
        path.resolve(__dirname, '../public/admin/mailer/mailer.scss'),
    ]);
};
