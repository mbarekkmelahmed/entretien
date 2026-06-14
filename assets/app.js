/*
 * Welcome to your app's main JavaScript file!
 *
 * We recommend including the built version of this JavaScript file
 * (and its CSS file) in your base layout (base.html.twig).
 */

// loads the Sass/SCSS, compiled into a single app.css file
import './styles/app.scss';

// jQuery is also made global ($ / jQuery) via Encore.autoProvidejQuery()
import $ from 'jquery';

// start the Stimulus application
import './bootstrap.js';

$(function () {
    console.log('test')
});
