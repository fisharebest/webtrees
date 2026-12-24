// webpack.config.mjs
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import MiniCssExtractPlugin from 'mini-css-extract-plugin';
import CssMinimizerPlugin from 'css-minimizer-webpack-plugin';
import TerserPlugin from 'terser-webpack-plugin';
import CopyPlugin from 'copy-webpack-plugin';
import rtlcss from 'postcss-rtlcss';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

// CSS entry points
const cssEntries = [
  'administration',
  'clouds',
  'colors',
  'fab',
  'minimal',
  'webtrees',
  'xenea',
  'vendor',
];

const cssEntryPoints = Object.fromEntries(
  cssEntries.map(name => [`css/${name}.min`, path.resolve(__dirname, `resources/css/${name}.css`)])
);

export default (env, argv) => {
  return {
    devtool: false,

    entry: {
      'js/vendor.min': path.resolve(__dirname, 'resources/js/vendor.js'),
      'js/tinymce.min': path.resolve(__dirname, 'resources/js/tinymce.js'),
      'js/administration.min': path.resolve(__dirname, 'resources/js/administration.js'),
      'js/setup.min': path.resolve(__dirname, 'resources/js/setup.js'),
      'js/webtrees.min': [
        path.resolve(__dirname, 'resources/js/webtrees.js'),
        path.resolve(__dirname, 'resources/js/statistics.js'),
        path.resolve(__dirname, 'resources/js/treeview.js'),
      ],
      ...cssEntryPoints,
    },

    output: {
      path: path.resolve(__dirname, 'public'),
      allowOutside: [path.resolve(__dirname, 'resources/fonts')],
      filename: '[name].js',
      clean: false,
    },

    module: {
      rules: [
        {
          test: /\.js$/,
          exclude: /node_modules/,
          use: {
            loader: 'babel-loader',
            options: {
              targets: 'defaults',
              presets: ['@babel/preset-env'],
            },
          },
        },
        {
          test: /\.css$/,
          use: [
            MiniCssExtractPlugin.loader,
            {
              loader: 'css-loader',
              options: {
                url: false,
                importLoaders: 1,
              },
            },
            {
              loader: 'postcss-loader',
              options: {
                postcssOptions: {
                  plugins: [
                    'postcss-import',
                    [rtlcss, { safeBothPrefix: true }],
                    'autoprefixer',
                    ['postcss-image-inliner', { assetPaths: ['resources/css'], maxFileSize: 0 }],
                  ],
                },
              },
            },
          ],
        },
      ],
    },

    plugins: [
      new MiniCssExtractPlugin({
        filename: '[name].css',
      }),
      new CopyPlugin({
        patterns: [
          { from: 'node_modules/leaflet/dist/images/*', to: 'css/images/[name][ext]' },
          { from: 'node_modules/dejavu-fonts-ttf/ttf/DejaVuSans.ttf', to: path.resolve(__dirname, 'resources/fonts/DejaVuSans.ttf') },
        ],
      }),
      {
        // Remove empty JS files generated from CSS-only entries
        apply(compiler) {
          compiler.hooks.afterEmit.tap('RemoveEmptyJsPlugin', () => {
            cssEntries.forEach(name => {
              const jsFile = path.resolve(__dirname, `public/css/${name}.min.js`);
              if (fs.existsSync(jsFile)) {
                fs.unlinkSync(jsFile);
              }
            });
          });
        },
      },
    ],

    optimization: {
      minimizer: [
        new TerserPlugin(),
        new CssMinimizerPlugin(),
      ],
    },

    performance: {
      hints: false,
    },
  };
};
