// Builds the stylesheet of the settings screens without Tailwind.
module.exports = (ctx) => ({
	plugins: [
		require('postcss-import'),
		require('postcss-nested'),
		require('autoprefixer'),
		...(ctx.env === 'production' ? [require('cssnano')({ preset: 'default' })] : []),
	],
});
