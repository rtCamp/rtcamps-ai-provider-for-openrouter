const wpPlugin = require( '@wordpress/eslint-plugin' );

module.exports = [
	{
		ignores: [
			'**/*.min.js',
			'**/node_modules/**',
			'**/vendor/**',
			'**/build/**',
			'assets/*.js',
		],
	},
	{
		files: [ '**/*.jsx', '**/*.ts', '**/*.tsx', '**/*.mts', '**/*.cts' ],
	},
	...wpPlugin.configs.recommended,
	{
		languageOptions: {
			globals: {
				AIProviderForOpenRouterByrtCampSettings: 'readonly',
			},
		},
		rules: {
			'@wordpress/no-unsafe-wp-apis': 'warn',
			'jsdoc/check-indentation': 'error',
			'no-shadow': 'warn',
			camelcase: 'off',
		},
	},
	{
		files: [ '**/*.ts', '**/*.tsx' ],
		rules: {
			'no-undef': 'off',
			'no-unused-vars': 'off',
			'jsdoc/require-param-type': 'off',
			'jsdoc/require-returns-type': 'off',
			'jsdoc/check-tag-names': 'off',
		},
	},
];
