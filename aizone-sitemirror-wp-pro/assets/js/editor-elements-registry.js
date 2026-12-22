/**
 * AI to WordPress Converter - Centralized Element Registry
 *
 * Single source of truth for every element type the visual editor can insert.
 * This file is loaded twice - once into the parent admin page (drives the
 * "Add Elements" panel UI) and once into the editor iframe (drives actual
 * DOM insertion) - so both contexts always agree on labels, categories,
 * icons, generated markup and nesting rules without a build step.
 *
 * To add a new insertable element in the future: add one entry to
 * AIS_ELEMENT_REGISTRY and, if it introduces a brand new category, add that
 * category to AIS_ELEMENT_CATEGORIES. Nothing else needs to change.
 *
 * By Imran Khadim - https://imrankhadim.com
 */
(function (root) {
    'use strict';

    var ICONS = {
        rect: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect></svg>',
        rectFilled: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><rect x="7" y="7" width="10" height="10" rx="1"></rect></svg>',
        columns2: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="12" y1="3" x2="12" y2="21"></line></svg>',
        columns3: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="9" y1="3" x2="9" y2="21"></line><line x1="15" y1="3" x2="15" y2="21"></line></svg>'
    };
    ICONS.column = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="3" width="10" height="18" rx="1"></rect></svg>';
    ICONS.spacer = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="3" x2="12" y2="8"></line><line x1="12" y1="16" x2="12" y2="21"></line><line x1="4" y1="12" x2="20" y2="12"></line></svg>';
    ICONS.heading = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 4v16"></path><path d="M18 4v16"></path><path d="M6 12h12"></path></svg>';
    ICONS.text = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="6" x2="20" y2="6"></line><line x1="4" y1="12" x2="20" y2="12"></line><line x1="4" y1="18" x2="14" y2="18"></line></svg>';
    ICONS.button = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="10" rx="3"></rect><line x1="8" y1="12" x2="16" y2="12"></line></svg>';
    ICONS.image = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>';
    ICONS.link = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>';
    ICONS.icon = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>';
    ICONS.divider = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="12" x2="20" y2="12"></line></svg>';
    ICONS.gallery = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="14" height="14" rx="2"></rect><rect x="8" y="10" width="14" height="10" rx="2"></rect></svg>';
    ICONS.video = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect></svg>';
    ICONS.audio = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18V5l12-2v13"></path><circle cx="6" cy="18" r="3"></circle><circle cx="18" cy="16" r="3"></circle></svg>';
    ICONS.iframe = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"></rect><line x1="3" y1="9" x2="21" y2="9"></line></svg>';
    ICONS.list = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="9" y1="6" x2="20" y2="6"></line><line x1="9" y1="12" x2="20" y2="12"></line><line x1="9" y1="18" x2="20" y2="18"></line><circle cx="4" cy="6" r="1"></circle><circle cx="4" cy="12" r="1"></circle><circle cx="4" cy="18" r="1"></circle></svg>';
    ICONS.quote = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21c3 0 7-1 7-8V5H3v8h4c0 3-2 5-4 5"></path><path d="M14 21c3 0 7-1 7-8V5h-7v8h4c0 3-2 5-4 5"></path></svg>';
    ICONS.table = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"></rect><line x1="3" y1="9" x2="21" y2="9"></line><line x1="3" y1="15" x2="21" y2="15"></line><line x1="12" y1="3" x2="12" y2="21"></line></svg>';
    ICONS.card = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"></rect><line x1="7" y1="9" x2="17" y2="9"></line><line x1="7" y1="13" x2="14" y2="13"></line></svg>';
    ICONS.badge = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="5"></circle><polyline points="8.5 13.5 7 22 12 19 17 22 15.5 13.5"></polyline></svg>';
    ICONS.social = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"></circle><circle cx="6" cy="12" r="3"></circle><circle cx="18" cy="19" r="3"></circle><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line></svg>';
    ICONS.accordion = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="5" rx="1"></rect><rect x="3" y="11" width="18" height="9" rx="1"></rect><polyline points="16 15 18 17 20 15"></polyline></svg>';
    ICONS.tabs = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h6v-2a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2h6"></path><rect x="3" y="7" width="18" height="14" rx="2"></rect></svg>';
    ICONS.alert = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>';
    ICONS.progress = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="10" width="18" height="4" rx="2"></rect><rect x="3" y="10" width="11" height="4" rx="2" fill="currentColor" stroke="none"></rect></svg>';
    ICONS.counter = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"></circle><path d="M9 9h1.5v6"></path><path d="M13.5 9H15a1.5 1.5 0 0 1 0 3h-1.5a1.5 1.5 0 0 0 0 3H15"></path></svg>';
    ICONS.pricing = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="3" width="16" height="18" rx="2"></rect><line x1="8" y1="8" x2="16" y2="8"></line><line x1="8" y1="17" x2="16" y2="17"></line><circle cx="12" cy="12.5" r="2.5"></circle></svg>';
    ICONS.testimonial = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"></circle><path d="M4 21c0-4 4-6 8-6s8 2 8 6"></path></svg>';
    ICONS.faq = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 2-3 4"></path><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>';
    ICONS.modal = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="16" rx="2"></rect><rect x="8" y="9" width="8" height="6" rx="1"></rect></svg>';
    ICONS.code = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 18 22 12 16 6"></polyline><polyline points="8 6 2 12 8 18"></polyline></svg>';

    var uid = 0;
    function nextSuffix() {
        uid += 1;
        return 'n' + Date.now().toString(36) + uid.toString(36);
    }

    // ------------------------------------------------------------------
    // Categories shown as section headers in the Add Elements panel
    // ------------------------------------------------------------------
    var AIS_ELEMENT_CATEGORIES = [
        { id: 'patterns', label: 'Quick blocks' },
        { id: 'forms', label: 'Forms' },
        { id: 'layout', label: 'Layout' },
        { id: 'basic', label: 'Basic' },
        { id: 'media', label: 'Media' },
        { id: 'content', label: 'Content' },
        { id: 'advanced', label: 'Advanced' }
    ];

    ICONS.shopCart = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l1.2 13H4.8L6 7Z"></path><path d="M9 10V6a3 3 0 0 1 6 0v4"></path></svg>';
    ICONS.shortcode = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3H6a2 2 0 0 0-2 2v4a2 2 0 0 1-2 2 2 2 0 0 1 2 2v4a2 2 0 0 0 2 2h2"></path><path d="M16 3h2a2 2 0 0 1 2 2v4a2 2 0 0 0 2 2 2 2 0 0 0-2 2v4a2 2 0 0 1-2 2h-2"></path></svg>';

    // ------------------------------------------------------------------
    // Element registry
    //   type            - unique key, matches data-ais-type on insertion
    //   label / icon     - Add Elements panel button
    //   category         - one of AIS_ELEMENT_CATEGORIES ids
    //   allowedParents   - null = any container; otherwise array of
    //                      data-ais-type values the element may be
    //                      dropped/inserted into (checked against the
    //                      closest ancestor that has a data-ais-type)
    //   html()           - returns the default outer HTML string
    // ------------------------------------------------------------------
    var AIS_ELEMENT_REGISTRY = [
        // ---------------- Layout ----------------
        {
            type: 'section', label: 'Blank Section', category: 'layout', icon: ICONS.rect,
            allowedParents: null,
            html: function () {
                return '<section class="ais-el-section" style="padding:60px 20px;background-color:#f8fafc;">' +
                    '<div class="ais-el-container" style="max-width:1200px;margin:0 auto;">' +
                    '<h2>New Section</h2><p>Double click to edit this text, or drag elements from the panel into this section.</p>' +
                    '</div></section>';
            }
        },
        {
            type: 'container', label: 'Container', category: 'layout', icon: ICONS.rectFilled,
            allowedParents: null,
            html: function () {
                return '<div class="ais-el-container" style="max-width:1200px;margin:0 auto;padding:20px;">' +
                    '<p>Container - drop elements here.</p></div>';
            }
        },
        {
            type: 'row-1', label: '1 Column Row', category: 'layout', icon: ICONS.rect,
            allowedParents: null,
            html: function () {
                return '<section class="ai-added-section" style="padding:50px 20px;background-color:#f8fafc;">' +
                    '<div class="ai-container" style="max-width:1200px;margin:0 auto;">' +
                    '<h2>Heading Title</h2><p>This is a single column row container. Double click text to edit it.</p>' +
                    '</div></section>';
            }
        },
        {
            type: 'row-2', label: '2 Column Row', category: 'layout', icon: ICONS.columns2,
            allowedParents: null,
            html: function () {
                return '<section class="ai-added-section" style="padding:50px 20px;background-color:#ffffff;">' +
                    '<div class="ai-container" style="max-width:1200px;margin:0 auto;display:grid;grid-template-columns:1fr 1fr;gap:30px;">' +
                    '<div class="ai-column" data-ais-type="column"><h3>Column Left</h3><p>Left column text.</p></div>' +
                    '<div class="ai-column" data-ais-type="column"><h3>Column Right</h3><p>Right column text.</p></div>' +
                    '</div></section>';
            }
        },
        {
            type: 'row-3', label: '3 Column Row', category: 'layout', icon: ICONS.columns3,
            allowedParents: null,
            html: function () {
                return '<section class="ai-added-section" style="padding:50px 20px;background-color:#f8fafc;">' +
                    '<div class="ai-container" style="max-width:1200px;margin:0 auto;display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px;">' +
                    '<div class="ai-column" data-ais-type="column"><h4>Column 1</h4><p>Text.</p></div>' +
                    '<div class="ai-column" data-ais-type="column"><h4>Column 2</h4><p>Text.</p></div>' +
                    '<div class="ai-column" data-ais-type="column"><h4>Column 3</h4><p>Text.</p></div>' +
                    '</div></section>';
            }
        },
        {
            type: 'column', label: 'Column', category: 'layout', icon: ICONS.column,
            allowedParents: ['row-1', 'row-2', 'row-3', 'container', 'section'],
            html: function () {
                return '<div class="ai-column" style="padding:10px;"><p>New column.</p></div>';
            }
        },
        {
            type: 'spacer', label: 'Spacer', category: 'layout', icon: ICONS.spacer,
            allowedParents: null,
            html: function () {
                return '<div class="ais-el-spacer" style="height:40px;width:100%;"></div>';
            }
        },

        // ---------------- Basic ----------------
        {
            type: 'heading', label: 'Heading', category: 'basic', icon: ICONS.heading,
            allowedParents: null,
            html: function () { return '<h2>New Heading Section</h2>'; }
        },
        {
            type: 'text', label: 'Paragraph', category: 'basic', icon: ICONS.text,
            allowedParents: null,
            html: function () { return '<p>This is a new paragraph block. Add details about your services, features, or company details here.</p>'; }
        },
        {
            type: 'button', label: 'Button', category: 'basic', icon: ICONS.button,
            allowedParents: null,
            html: function () {
                return '<a href="#" class="btn" data-ais-type="button" style="display:inline-block;padding:12px 24px;background-color:var(--ais-color-primary, #f97316);color:#ffffff;text-decoration:none;border-radius:6px;font-weight:600;">Button Text</a>';
            }
        },
        {
            type: 'image', label: 'Image', category: 'basic', icon: ICONS.image,
            allowedParents: null,
            html: function () {
                return '<img loading="lazy" decoding="async" src="https://images.unsplash.com/photo-1618005182384-a83a8bd57fbe?q=80&w=600&auto=format&fit=crop" alt="Abstract Art" style="max-width:100%;height:auto;border-radius:8px;display:block;margin:15px 0;" />';
            }
        },
        {
            type: 'link', label: 'Link', category: 'basic', icon: ICONS.link,
            allowedParents: null,
            html: function () {
                return '<a href="#" data-ais-type="link" style="color:var(--ais-color-primary, #f97316);text-decoration:underline;">Link text</a>';
            }
        },
        {
            type: 'icon', label: 'Icon', category: 'basic', icon: ICONS.icon,
            allowedParents: null,
            html: function (ctx) {
                var svgContent = (ctx && ctx.svgMarkup) ? ctx.svgMarkup : ICONS.icon;
                return '<div class="ai-icon-badge" data-ais-type="icon" style="display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;background-color:rgba(249,115,22,0.12);color:var(--ais-color-primary, #f97316);border-radius:50%;padding:10px;margin:10px 0;">' + svgContent + '</div>';
            }
        },
        {
            type: 'divider', label: 'Divider', category: 'basic', icon: ICONS.divider,
            allowedParents: null,
            html: function () { return '<hr class="ais-el-divider" style="border:none;border-top:1px solid #e5e7eb;margin:20px 0;" />'; }
        },

        // ---------------- Media ----------------
        {
            type: 'gallery', label: 'Gallery', category: 'media', icon: ICONS.gallery,
            allowedParents: null,
            html: function () {
                var imgs = [
                    'https://images.unsplash.com/photo-1618005182384-a83a8bd57fbe?q=80&w=400&auto=format&fit=crop',
                    'https://images.unsplash.com/photo-1506744038136-46273834b3fb?q=80&w=400&auto=format&fit=crop',
                    'https://images.unsplash.com/photo-1441974231531-c6227db76b6e?q=80&w=400&auto=format&fit=crop'
                ];
                var html = '<div class="ais-el-gallery" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,150px),1fr));gap:12px;">';
                imgs.forEach(function (src) {
                    html += '<img loading="lazy" decoding="async" src="' + src + '" alt="Gallery image" style="width:100%;height:160px;object-fit:cover;border-radius:8px;" />';
                });
                html += '</div>';
                return html;
            }
        },
        {
            type: 'video', label: 'Video', category: 'media', icon: ICONS.video,
            allowedParents: null,
            html: function () {
                return '<video controls style="max-width:100%;border-radius:8px;display:block;"><source src="" type="video/mp4">Your browser does not support the video tag.</video>';
            }
        },
        {
            type: 'audio', label: 'Audio', category: 'media', icon: ICONS.audio,
            allowedParents: null,
            html: function () { return '<audio controls style="width:100%;"><source src="" type="audio/mpeg"></audio>'; }
        },
        {
            type: 'iframe', label: 'Iframe', category: 'media', icon: ICONS.iframe,
            allowedParents: null,
            html: function () {
                return '<div class="ais-el-iframe-wrap" style="position:relative;padding-top:56.25%;width:100%;"><iframe src="about:blank" loading="lazy" referrerpolicy="no-referrer" style="position:absolute;inset:0;width:100%;height:100%;border:0;border-radius:8px;" title="Embedded content"></iframe></div>';
            }
        },

        // ---------------- Content ----------------
        {
            type: 'list', label: 'List', category: 'content', icon: ICONS.list,
            allowedParents: null,
            html: function () {
                return '<ul class="ais-el-list" style="padding-left:20px;line-height:1.8;"><li>First list item</li><li>Second list item</li><li>Third list item</li></ul>';
            }
        },
        {
            type: 'quote', label: 'Quote', category: 'content', icon: ICONS.quote,
            allowedParents: null,
            html: function () {
                return '<blockquote class="ais-el-quote" style="margin:0;padding:16px 20px;border-left:4px solid var(--ais-color-primary, #f97316);background:#f8fafc;font-style:italic;color:#374151;">"This is a quotable piece of text. Double click to edit."</blockquote>';
            }
        },
        {
            type: 'table', label: 'Table', category: 'content', icon: ICONS.table,
            allowedParents: null,
            html: function () {
                return '<table class="ais-el-table" style="width:100%;border-collapse:collapse;">' +
                    '<thead><tr><th style="border:1px solid #e5e7eb;padding:8px;text-align:left;">Column A</th><th style="border:1px solid #e5e7eb;padding:8px;text-align:left;">Column B</th></tr></thead>' +
                    '<tbody><tr><td style="border:1px solid #e5e7eb;padding:8px;">Row 1</td><td style="border:1px solid #e5e7eb;padding:8px;">Value 1</td></tr>' +
                    '<tr><td style="border:1px solid #e5e7eb;padding:8px;">Row 2</td><td style="border:1px solid #e5e7eb;padding:8px;">Value 2</td></tr></tbody></table>';
            }
        },
        {
            type: 'card', label: 'Card', category: 'content', icon: ICONS.card,
            allowedParents: null,
            html: function () {
                return '<div class="ais-el-card" style="border:1px solid #e5e7eb;border-radius:10px;padding:20px;max-width:340px;">' +
                    '<h3 style="margin:0 0 8px;">Card Title</h3><p style="margin:0;color:#4b5563;">Short supporting description for this card goes here.</p></div>';
            }
        },
        {
            type: 'badge', label: 'Badge', category: 'content', icon: ICONS.badge,
            allowedParents: null,
            html: function () {
                return '<span class="ais-el-badge" style="display:inline-block;padding:4px 10px;border-radius:999px;background:var(--ais-color-primary, #f97316);color:#fff;font-size:12px;font-weight:600;">New</span>';
            }
        },
        {
            type: 'social-links', label: 'Social Links', category: 'content', icon: ICONS.social,
            allowedParents: null,
            html: function () {
                // v7.0.3: proper brand SVG icons (not a single share icon).
                // Each icon is a real <a> so the editor's social-icon
                // detection shows the Link URL controls on click.
                function brand(path, label, href) {
                    return '<a href="' + href + '" target="_blank" rel="noopener" aria-label="' + label + '" class="ais-el-social-link" style="width:40px;height:40px;border-radius:50%;background:#f1f5f9;display:inline-flex;align-items:center;justify-content:center;color:#374151;text-decoration:none;">'
                        + '<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="' + path + '"/></svg></a>';
                }
                return '<div class="ais-el-social" style="display:flex;gap:10px;flex-wrap:wrap;">' +
                    brand('M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z', 'Facebook', 'https://facebook.com/') +
                    brand('M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z', 'X', 'https://x.com/') +
                    brand('M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z', 'Instagram', 'https://instagram.com/') +
                    brand('M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z', 'LinkedIn', 'https://linkedin.com/') +
                    brand('M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z', 'YouTube', 'https://youtube.com/') +
                    '</div>';
            }
        },

        // ---------------- Advanced ----------------
        {
            type: 'accordion', label: 'Accordion', category: 'advanced', icon: ICONS.accordion,
            allowedParents: null,
            html: function () {
                function item(q, a) {
                    return '<details class="ais-accordion-item" style="border:1px solid #e5e7eb;border-radius:8px;margin-bottom:8px;padding:12px 16px;"><summary style="cursor:pointer;font-weight:600;">' + q + '</summary><div style="margin-top:8px;color:#4b5563;">' + a + '</div></details>';
                }
                return '<div class="ais-el-accordion">' +
                    item('Accordion item one', 'Answer content for the first item. Double click to edit.') +
                    item('Accordion item two', 'Answer content for the second item.') +
                    '</div>';
            }
        },
        {
            type: 'tabs', label: 'Tabs', category: 'advanced', icon: ICONS.tabs,
            allowedParents: null,
            html: function () {
                var g = nextSuffix();
                return '<div class="ais-el-tabs" data-ais-tabs-group="' + g + '">' +
                    '<div class="ais-tabs-nav" style="display:flex;gap:4px;border-bottom:2px solid #e5e7eb;">' +
                    '<button type="button" class="ais-tab-btn active" data-tab-target="' + g + '-1" style="padding:10px 16px;border:none;background:none;cursor:pointer;font-weight:600;border-bottom:2px solid var(--ais-color-primary, #f97316);margin-bottom:-2px;">Tab One</button>' +
                    '<button type="button" class="ais-tab-btn" data-tab-target="' + g + '-2" style="padding:10px 16px;border:none;background:none;cursor:pointer;font-weight:600;color:#6b7280;">Tab Two</button>' +
                    '</div>' +
                    '<div class="ais-tab-panel" id="' + g + '-1" style="padding:16px 0;">Content for the first tab.</div>' +
                    '<div class="ais-tab-panel" id="' + g + '-2" style="padding:16px 0;display:none;">Content for the second tab.</div>' +
                    '</div>';
            }
        },
        {
            type: 'alert', label: 'Alert', category: 'advanced', icon: ICONS.alert,
            allowedParents: null,
            html: function () {
                return '<div class="ais-el-alert" style="display:flex;gap:10px;align-items:flex-start;padding:14px 16px;border-radius:8px;background:#fff7ed;border:1px solid #fdba74;color:#9a3412;">' + ICONS.alert + '<div>This is an alert message. Double click to edit.</div></div>';
            }
        },
        {
            type: 'progress-bar', label: 'Progress Bar', category: 'advanced', icon: ICONS.progress,
            allowedParents: null,
            html: function () {
                return '<div class="ais-el-progress" style="background:#e5e7eb;border-radius:999px;height:12px;overflow:hidden;">' +
                    '<div class="ais-el-progress-fill" style="width:65%;height:100%;background:var(--ais-color-primary, #f97316);"></div></div>';
            }
        },
        {
            type: 'counter', label: 'Counter', category: 'advanced', icon: ICONS.counter,
            allowedParents: null,
            html: function () {
                return '<div class="ais-el-counter" style="text-align:center;"><div style="font-size:40px;font-weight:800;color:var(--ais-color-primary, #f97316);">500+</div><div style="color:#6b7280;font-size:13px;">Happy Customers</div></div>';
            }
        },
        {
            type: 'pricing-card', label: 'Pricing Card', category: 'advanced', icon: ICONS.pricing,
            allowedParents: null,
            html: function () {
                return '<div class="ais-el-pricing" style="border:1px solid #e5e7eb;border-radius:12px;padding:28px 24px;max-width:300px;text-align:center;">' +
                    '<div style="font-weight:700;font-size:14px;color:#6b7280;text-transform:uppercase;letter-spacing:0.5px;">Plan Name</div>' +
                    '<div style="font-size:36px;font-weight:800;margin:12px 0;">$29<span style="font-size:14px;font-weight:500;color:#6b7280;">/mo</span></div>' +
                    '<ul style="list-style:none;padding:0;margin:0 0 20px;color:#4b5563;text-align:left;line-height:2;">' +
                    '<li>Feature one</li><li>Feature two</li><li>Feature three</li></ul>' +
                    '<a href="#" style="display:block;padding:12px;border-radius:8px;background:var(--ais-color-primary, #f97316);color:#fff;text-decoration:none;font-weight:600;">Choose Plan</a></div>';
            }
        },
        {
            type: 'testimonial', label: 'Testimonial', category: 'advanced', icon: ICONS.testimonial,
            allowedParents: null,
            html: function () {
                return '<div class="ais-el-testimonial" style="text-align:center;max-width:480px;">' +
                    '<p style="font-style:italic;color:#374151;">"This product completely changed how we work. Highly recommended."</p>' +
                    '<div style="font-weight:700;margin-top:12px;">Jane Doe</div><div style="font-size:12px;color:#6b7280;">CEO, Company Inc.</div></div>';
            }
        },
        {
            type: 'faq-item', label: 'FAQ', category: 'advanced', icon: ICONS.faq,
            allowedParents: null,
            html: function () {
                return '<details class="ais-el-faq" style="border-bottom:1px solid #e5e7eb;padding:14px 0;"><summary style="cursor:pointer;font-weight:600;">Frequently asked question?</summary><div style="margin-top:8px;color:#4b5563;">Answer to the frequently asked question goes here.</div></details>';
            }
        },
        {
            type: 'modal-trigger', label: 'Modal Trigger', category: 'advanced', icon: ICONS.modal,
            allowedParents: null,
            html: function () {
                return '<a href="#" class="ais-el-modal-trigger" data-ais-type="modal-trigger" style="display:inline-block;padding:12px 24px;background:#111827;color:#fff;text-decoration:none;border-radius:6px;font-weight:600;">Open Modal</a>';
            }
        },
        {
            type: 'shortcode', label: 'Shortcode', category: 'advanced', icon: ICONS.shortcode,
            allowedParents: null,
            html: function () {
                // The tag lives as the element's own text: that is what the
                // user edits, and what runs on the live page. Showing it in
                // monospace makes it obvious this box is code, not copy.
                return '<div class="ais-el-shortcode" style="padding:14px 16px;border:1px dashed #cbd5e1;border-radius:8px;' +
                    'background:#f8fafc;font:600 13px/1.6 Consolas,Monaco,monospace;color:#334155;text-align:center;">' +
                    '[your_shortcode]</div>';
            }
        },
        {
            type: 'custom-html', label: 'Custom HTML', category: 'advanced', icon: ICONS.code,
            allowedParents: null,
            html: function () {
                return '<div class="ais-el-custom-html" style="padding:16px;border:1px dashed #d1d5db;border-radius:8px;color:#6b7280;font-size:13px;">Custom HTML block. Double click to edit its content.</div>';
            }
        }
    ];

    // Plain semantic markup. No widget bundles or layout observers on published pages.
    const grid = 'display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr));gap:clamp(16px,2.4vw,28px);align-items:stretch';
    const space = 'padding:clamp(28px,5vw,72px) clamp(16px,4vw,32px)';
    const ink = '#0f172a', mut = '#526179', acc = '#1954cd';
    const btn = (label, dark) => '<a href="#contact" style="display:inline-flex;align-items:center;justify-content:center;min-height:48px;box-sizing:border-box;text-decoration:none;padding:0 24px;border-radius:14px;font-weight:700;font-size:15px;'+(dark?'background:'+acc+';color:#fff':'background:#f1f5f9;color:'+ink)+'">'+label+'</a>';
    const button = btn('Get in touch', true);
    const card = 'padding:28px;border-radius:20px;border:1px solid #e2e8f0;background:#fff;color:'+ink+';box-sizing:border-box;box-shadow:0 1px 2px rgba(15,23,42,.04)';
    const head = (eyebrow, title, lead) => '<div style="text-align:center;max-width:640px;margin:0 auto clamp(28px,4vw,48px)"><p style="margin:0 0 10px;font-size:12.5px;font-weight:800;letter-spacing:.16em;text-transform:uppercase;color:'+acc+'">'+eyebrow+'</p><h2 style="text-wrap:balance;margin:0 0 12px;font-size:clamp(28px,3.6vw,42px);line-height:1.15;letter-spacing:-.02em;color:'+ink+'">'+title+'</h2>'+(lead?'<p style="margin:0;font-size:16.5px;line-height:1.6;color:'+mut+'">'+lead+'</p>':'')+'</div>';
    function pattern(type,label,icon,markup,extra) {
        AIS_ELEMENT_REGISTRY.push({type:type,label:label,category:'patterns',icon:icon,allowedParents:null,
            html:function(){return '<section data-ais-type="'+type+'" style="'+space+(extra||'')+'">'+markup+'</section>';}});
    }
    pattern('sm-hero','Hero banner',ICONS.heading,
        '<div style="max-width:880px;margin:0 auto;text-align:center"><p style="margin:0 0 14px;font-size:12.5px;font-weight:800;letter-spacing:.16em;text-transform:uppercase;color:'+acc+'">Welcome</p><h2 style="text-wrap:balance;font-size:clamp(34px,5.4vw,64px);line-height:1.08;letter-spacing:-.03em;margin:0 0 18px;color:'+ink+'">Plan your next step with confidence</h2><p style="margin:0 auto 28px;max-width:600px;font-size:clamp(16px,1.6vw,19px);line-height:1.6;color:'+mut+'">Explain in one or two sentences what you offer and who it is for.</p><div style="display:flex;flex-wrap:wrap;gap:12px;justify-content:center">'+button+btn('Learn more',false)+'</div></div>',
        ';background:linear-gradient(180deg,#eef4ff,#fff);border-radius:24px');
    const dot = n => '<span style="display:inline-flex;width:44px;height:44px;border-radius:14px;background:#e8f0ff;color:'+acc+';align-items:center;justify-content:center;font-weight:800;font-size:17px;margin-bottom:16px">'+n+'</span>';
    pattern('sm-features','Feature cards',ICONS.column,
        head('Why us','Everything you need in one place','Three short reasons to choose you.')+'<div style="'+grid+'">'+['Clear and simple','Fast and reliable','Friendly support'].map((title,i)=>'<article style="'+card+'">'+dot(i+1)+'<h3 style="margin:0 0 8px;font-size:19px;color:'+ink+'">'+title+'</h3><p style="margin:0;line-height:1.6;color:'+mut+'">'+['Describe the first benefit in a sentence.','Describe the second benefit in a sentence.','Describe the third benefit in a sentence.'][i]+'</p></article>').join('')+'</div>');
    pattern('sm-faq','FAQ accordion',ICONS.list,
        head('Questions','Frequently asked questions','')+'<div style="max-width:760px;margin:0 auto;display:grid;gap:12px">'+['How do I get started?','Where can I find more details?','How do I contact you?'].map((q,i)=>'<details style="'+card+';padding:18px 22px"><summary style="cursor:pointer;font-weight:700;font-size:16.5px;color:'+ink+'">'+q+'</summary><p style="margin:12px 0 0;line-height:1.6;color:'+mut+'">'+['Write a short, helpful answer here.','Write a short, helpful answer here.','Write a short, helpful answer here.'][i]+'</p></details>').join('')+'</div>');
    // One price card. Cards share the same rows (flex column, list grows) so
    // prices and buttons line up even when the lists differ in length.
    const plan = (name, sub, price, items, hot) => '<article style="position:relative;display:flex;flex-direction:column;box-sizing:border-box;padding:34px 30px;border-radius:24px;'+(hot?'background:'+ink+';color:#fff;border:1px solid '+ink+';box-shadow:0 28px 56px -26px rgba(15,23,42,.5)':'background:#fff;color:'+ink+';border:1px solid #e2e8f0')+'">'
        +(hot?'<span style="position:absolute;top:-14px;left:50%;transform:translateX(-50%);background:#ea580c;color:#fff;font-size:12px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;padding:6px 14px;border-radius:999px;white-space:nowrap">Most popular</span>':'')
        +'<h3 style="margin:0 0 6px;font-size:19px;color:inherit">'+name+'</h3><p style="margin:0 0 20px;font-size:14px;line-height:1.5;color:'+(hot?'#94a3b8':mut)+'">'+sub+'</p>'
        +'<p style="margin:0 0 24px;font-size:48px;font-weight:800;letter-spacing:-.04em;line-height:1;color:inherit"><span style="font-size:22px;vertical-align:super;font-weight:700">$</span>'+price+'<span style="font-size:14px;font-weight:500;letter-spacing:0;color:'+(hot?'#94a3b8':mut)+'"> /month</span></p>'
        +'<ul style="list-style:none;margin:0 0 28px;padding:0;display:grid;gap:12px;align-content:start;flex:1">'+items.map(t=>'<li style="display:flex;gap:10px;align-items:flex-start;font-size:14.5px;line-height:1.45"><span aria-hidden="true" style="flex:none;color:'+(hot?'#fb923c':'#059669')+';font-weight:800">&#10003;</span>'+t+'</li>').join('')+'</ul>'
        +'<a href="#contact" style="display:flex;align-items:center;justify-content:center;min-height:50px;box-sizing:border-box;text-decoration:none;border-radius:14px;font-weight:700;font-size:15px;'+(hot?'background:#ea580c;color:#fff':'background:#f1f5f9;color:'+ink)+'">Choose '+name+'</a></article>';
    pattern('sm-offers','Pricing cards',ICONS.table,
        head('Pricing','Simple plans, clear prices','Sample prices. Replace them with your own.')+'<div style="'+grid+';padding-top:16px">'
        +plan('Basic','For getting started.','29',['One main service','Email support','Clear written summary'],false)
        +plan('Standard','Our most popular plan.','59',['Everything in Basic','Priority booking','Same-day replies','Monthly review'],true)
        +plan('Premium','Full care, nothing to think about.','99',['Everything in Standard','Direct phone line','Weekly check-ins','Yearly review'],false)+'</div>');
    pattern('sm-contact','Contact links',ICONS.button,
        head('Contact','Talk to us','We usually reply within one working day.')+'<div style="'+grid+'">'
        +[['Email','<a href="mailto:hello@example.com" style="color:'+acc+';font-weight:600">hello@example.com</a>'],['Phone','<a href="tel:+10000000000" style="color:'+acc+';font-weight:600">+1 000 000 0000</a>'],['Visit us','<a href="#location" style="color:'+acc+';font-weight:600">View location</a>']].map(r=>'<article style="'+card+';text-align:center"><h3 style="margin:0 0 8px;font-size:17px;color:'+ink+'">'+r[0]+'</h3><p style="margin:0">'+r[1]+'</p></article>').join('')+'</div>');
    pattern('sm-steps','Process steps',ICONS.list,
        head('How it works','Three simple steps','')+'<ol style="'+grid+';list-style:none;margin:0;padding:0">'+['Tell us what you need','Choose an option','Confirm and relax'].map((t,i)=>'<li style="'+card+'">'+dot(i+1)+'<h3 style="margin:0 0 8px;font-size:18px;color:'+ink+'">'+t+'</h3><p style="margin:0;line-height:1.6;color:'+mut+'">Add one short line about this step.</p></li>').join('')+'</ol>');

    function formWidget(key,label,fields,submit){
        AIS_ELEMENT_REGISTRY.push({type:'sm-'+key+'-form',label:label,category:'forms',icon:ICONS.list,allowedParents:null,html:function(){
            const fieldStyle='width:100%;display:block;margin-top:6px;padding:11px 13px;border-radius:9px;background:white;border:1px solid #cdd5df;box-sizing:border-box;color:#172136;font:inherit';
            return '<form method="post" data-ais-form-id="'+key+'" style="display:grid;gap:16px;padding:clamp(16px,4vw,32px);border:1px solid #dce3eb;border-radius:18px;background:white;color:#172136">'+
              fields.map(([name,title,type])=>'<label style="font-size:15px"><span>'+title+'</span>'+
                (type==='textarea'?'<textarea rows="4"':'<input type="'+type+'"')+' name="ais_'+name+'" style="'+fieldStyle+'"'+(name==='subject'?'':' required')+'>'+(type==='textarea'?'</textarea>':'')+'</label>').join('')+
              '<button type="submit" style="border:0;padding:13px 19px;border-radius:9px;background:#165cdd;color:white;font-weight:600;cursor:pointer">'+submit+'</button></form>';
        }});
    }
    const email=['email','Email','email'];
    formWidget('contact','Contact form',[['name','Name','text'],email,['subject','Subject (optional)','text'],['message','Message','textarea']],'Send message');
    formWidget('newsletter','Email signup',[email],'Sign up');
    // Lightweight widgets keep their settings in the document, including saved sections.
    AIS_ELEMENT_CATEGORIES.splice(1,0,{id:'studio',label:'Studio widgets'});
    const slideControls='<div class="smx-controls"><button type="button" aria-label="Previous slide" data-step="-1">&#8592;</button><button type="button" aria-label="Next slide" data-step="1">&#8594;</button></div>';
    const rail=body=>'<div class="smx-rail" tabindex="0" aria-label="Slides">'+body+'</div>'+slideControls;
    const picture='<div class="smx-placeholder">Select this block and choose images in Edit</div>';
    const cards=(titles,copy)=>'<div class="smx-cards">'+titles.map((title,i)=>'<article><h3>'+title+'</h3><p>'+copy[i]+'</p></article>').join('')+'</div>';
    const items=[
        ['layout','Responsive grid','column',cards(['First','Second','Third'],['Add your content','Describe a benefit','Share a detail'])],
        ['rooms','Room collection','gallery',cards(['Courtyard room','Valley suite','Family lodge'],['Two guests · Garden view','Private terrace · Breakfast included','Four guests · Two bedrooms'])],
        ['plans','Compare plans','column',cards(['Essential','Plus','Premier'],['$19 / month','$39 / month','$69 / month'])],
        ['services','Service cards','column',cards(['Discover','Design','Deliver'],['Tell us your goals.','Review your options.','Launch with confidence.'])],
        ['chart','Comparison chart','column','<h2>Guest ratings</h2>'+['Comfort','Location','Dining'].map((n,i)=>'<div><span>'+n+'</span><meter min="0" max="100" value="'+(90-i*5)+'"></meter><b>'+(90-i*5)+'%</b></div>').join('')],
        ['gallery','Lightbox gallery','gallery',picture],
        ['slider','Image slider','image',picture],
        ['reviews','Review carousel','testimonial',rail([1,2,3].map(i=>'<figure><blockquote>Replace this with a customer review.</blockquote><figcaption>Reviewer '+i+'</figcaption></figure>').join(''))],
        ['clock','Countdown','counter','<strong>Offer ends in</strong><output>Choose a date in Edit</output>'],
        ['toc','Table of contents','list','<strong>On this page</strong><ol><li>Headings appear on the live page.</li></ol>'],
        ['progress','Reading progress','progress','<div class="smx-meter">Reading progress</div>'],
        ['share','Share page','social','<button type="button">Share this page</button><small role="status"></small>'],
        ['chat','WhatsApp button','link','<span>Set your WhatsApp number in Edit</span>'],
        ['prices','Price list','pricing','<h3>Our services</h3>'+['Airport transfer','Guided tour','Private dinner'].map(name=>'<div><span>'+name+'</span><strong>On request</strong></div>').join('')],
        ['headline','Animated headline','heading','<h2>Discover our <em>favourite places</em></h2>'],
        ['flip','Flip card','card','<details><summary>View details</summary><p>Describe your service here.</p></details>'],
        ['menu','Expandable menu','tabs','<details><summary>Explore</summary><div role="navigation"><a href="#rooms">Rooms</a><a href="#dining">Dining</a><a href="#contact">Contact</a></div></details>'],
        ['posts','Latest posts grid','column','<h2>Latest posts</h2><div class="smx-posts">Published posts appear on the live page.</div>'],
        ['loop','Loop grid (posts, products)','column','<div class="smx-loop"><p class="smx-placeholder">Loading items...</p></div>',' data-post="post" data-count="6" data-cols="3" data-order="date" data-term="" data-show="image,title,date,excerpt" data-fields="" data-button="Read more"'],
        ['search','Site search','icon','<label>Search this website<input type="search" placeholder="Search posts and pages" aria-label="Search"></label>'],
        ['portfolio','Portfolio grid','gallery',picture],
        ['video','Video player','video','<div class="smx-placeholder">Choose a video in Edit</div>']
    ];
    items.forEach(([key,label,icon,html,attrs=''])=>AIS_ELEMENT_REGISTRY.push({
        type:'smx-'+key,label,category:'studio',icon:ICONS[icon],allowedParents:null,
        html:()=>'<section data-smx="'+key+'"'+attrs+'>'+html+'</section>'
    }));

    // v15.9.0: shop parts, only when the server says WooCommerce is active.
    const shop=root.smwpKit&&root.smwpKit.shop;
    if(shop){
        AIS_ELEMENT_CATEGORIES.push({id:'shop',label:'Shop'});
        shop.parts.forEach(([key,label])=>AIS_ELEMENT_REGISTRY.push({
            type:'shop-'+key,label:label,category:'shop',icon:key==='cart'?ICONS.shopCart:key==='pictures'?ICONS.image:key==='products'||key==='related'?ICONS.column:key==='title'||key==='archive-title'?ICONS.heading:ICONS.pricing||ICONS.rect,allowedParents:null,
            html:()=>'<div data-smx="shop" data-part="'+key+'"><div class="smx-shop"><p class="smx-placeholder">'+label+'</p></div></div>'
        }));
    }

    // Everyday building blocks first; specialised widgets after them.
    const groupOrder=['basic','layout','media','content','forms','shop','studio','patterns','advanced'];
    AIS_ELEMENT_CATEGORIES.sort((a,b)=>groupOrder.indexOf(a.id)-groupOrder.indexOf(b.id));

    root.AIS_ELEMENT_CATEGORIES = AIS_ELEMENT_CATEGORIES;
    root.AIS_ELEMENT_REGISTRY = AIS_ELEMENT_REGISTRY;
    root.AIS_ELEMENT_REGISTRY_MAP = AIS_ELEMENT_REGISTRY.reduce(function (map, entry) {
        map[entry.type] = entry;
        return map;
    }, {});

})(typeof window !== 'undefined' ? window : this);
