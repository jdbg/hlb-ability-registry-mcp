// The plugin's own config, so ESLint doesn't use a config from a parent
// directory when the plugin sits inside a site repository.
import humanmade from '@humanmade/eslint-config';

export default [
	{
		ignores: [ '**/build/**', '**/node_modules/**', '**/vendor/**', '**/*.min.js' ],
	},
	...humanmade,
	{
		rules: {
			'react/jsx-uses-vars': 'error',
			'react/jsx-uses-react': 'error',
		},
	},
	{
		// Prop order is the saved markup's attribute order; reordering it invalidates existing blocks.
		files: [ '**/save.js', '**/deprecated.js', '**/deprecated/**' ],
		rules: {
			'react/jsx-sort-props': 'off',
		},
	},
];
