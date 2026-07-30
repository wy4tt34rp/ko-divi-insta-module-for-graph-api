const path = require('path');

module.exports = {
  mode: process.env.NODE_ENV === 'development' ? 'development' : 'production',
  entry: './src/index.jsx',
  externals: {
    react: ['vendor', 'React'],
    '@wordpress/hooks': ['vendor', 'wp', 'hooks'],
    '@divi/module': ['divi', 'module'],
    '@divi/module-library': ['divi', 'moduleLibrary'],
    '@divi/rest': ['divi', 'rest'],
  },
  module: {
    rules: [{
      test: /\.jsx?$/,
      exclude: /node_modules/,
      use: {
        loader: 'babel-loader',
        options: {
          cacheDirectory: false,
          presets: [
            ['@babel/preset-env', {
              modules: false,
              targets: '> 1%, not dead',
            }],
            '@babel/preset-react',
          ],
        },
      },
    }],
  },
  resolve: {
    extensions: ['.js', '.jsx', '.json'],
  },
  output: {
    filename: 'ko-divi-insta-module-for-graph-api-builder.js',
    path: path.resolve(__dirname, 'assets/js'),
  },
  devtool: false,
};
