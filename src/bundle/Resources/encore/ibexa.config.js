const fs = require('fs');
const path = require('path');

const GENERATOR_DEFAULTS = path.resolve(__dirname, '../public/scss/_generator-defaults.scss');

// Cohesivo's prototype generator writes the project's brand values to public/variables.scss.
// When that file exists it wins, so partners restyle Helse without touching the package;
// otherwise the bundled defaults keep the build working on a fresh install.
const resolveGeneratorVariables = (projectDir) => {
    const projectVariables = path.resolve(projectDir, 'public/variables.scss');

    return fs.existsSync(projectVariables) ? projectVariables : GENERATOR_DEFAULTS;
};

module.exports = (Encore) => {
    Encore
        .addEntry('helse-styles', [path.resolve(__dirname, '../public/scss/helse.scss')])
        .addEntry('helse-js', [path.resolve(__dirname, '../public/js/helse.js')])
        // Encore runs from the project root, so cwd is the project directory.
        .addAliases({ 'helse-generator-variables': resolveGeneratorVariables(process.cwd()) });
};

module.exports.resolveGeneratorVariables = resolveGeneratorVariables;
