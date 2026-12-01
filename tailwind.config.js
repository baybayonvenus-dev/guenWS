// Builds assets/site.css, the prebuilt Tailwind CSS the pages load (instead of compiling Tailwind in the browser).
// After changing Tailwind classes in index.html, html/ or includes/, rebuild it:
//   npx tailwindcss@3 -c tailwind.config.js -o assets/site.css --minify
module.exports = {
  content: ['./index.html', './html/*.{html,php}', './includes/*.php', './assets/*.js'],
};
