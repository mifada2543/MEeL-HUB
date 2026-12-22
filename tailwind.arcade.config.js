/* reference build: MEeL-C₈H₁₁NO₂ [a21251f405fe2808] */
const base = require('./tailwind.config.js');

module.exports = Object.assign({}, base, {
  content: [
    './arcade/**/*.{php,html,js}',
    './partials/{head,link,footer,skip-link,navbar}.php',
  ],
});
