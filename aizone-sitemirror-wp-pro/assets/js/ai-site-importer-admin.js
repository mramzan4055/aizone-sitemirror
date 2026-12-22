/**
 * AI to WordPress Converter - Admin JavaScript
 * Handles URL import, file upload, progress tracking, and result display.
 */
(function ($) {
    'use strict';

    var AIImporter = {

        init: function () {
            this.bindTabs();
            this.bindUrlForm();
            this.bindFileForm();
            this.bindSettingsForm();
        },

        /* ── Tabs ────────────────────────────────────────── */

        bindTabs: function () {
            $(document).on('click', '.tab-btn', function (e) {
                e.preventDefault();
                var tab = $(this).data('tab');

                $('.tab-btn').removeClass('active');
                $(this).addClass('active');

                $('.ai-site-importer-tab-content').removeClass('active');
                $('#' + tab).addClass('active');
            });
        },

        /* ── URL Import Form ────────────────────────────── */

        bindUrlForm: function () {
            var self = this;

            $('#ai-site-importer-url-form').on('submit', function (e) {
                e.preventDefault();

                var $form    = $(this);
                var $btn     = $('#btn-import-url');
                var $progress = $('#ai-site-importer-progress');
                var $result  = $('#ai-site-importer-result');
                var url      = $('#import-url').val().trim();

                if (!url) {
                    self.showResult($result, 'error', 'Please enter a valid URL.');
                    return;
                }

                $btn.prop('disabled', true).addClass('loading');
                $result.hide();
                $progress.show();
                self.updateProgress($progress, 10, aiSiteImporter.i18n.fetching);

                self.fetchUrl(url, function (response) {
                    if (!response.success) {
                        self.showResult($result, 'error', response.data.message);
                        self.resetForm($btn, $progress);
                        return;
                    }

                    self.updateProgress($progress, 35, aiSiteImporter.i18n.importing);

                    var title = $('#import-page-title').val().trim() || response.data.title;

                    self.processImport({
                        html:        response.data.html,
                        source_url:  url,
                        page_title:  title,
                        post_status: $('#import-status').val(),
                        post_author: $('#import-author').val(),
                        css_isolation: $('input[name="css_isolation"]:checked').val() || '0'
                    }, function (result) {
                        self.handleImportResult(result, $result, $btn, $progress);
                    });

                }, function (error) {
                    self.showResult($result, 'error', error);
                    self.resetForm($btn, $progress);
                });
            });
        },

        /* ── File Upload Form ───────────────────────────── */

        bindFileForm: function () {
            var self = this;

            $('#ai-site-importer-file-form').on('submit', function (e) {
                e.preventDefault();

                var $form    = $(this);
                var $btn     = $('#btn-import-file');
                var $progress = $('#ai-site-importer-file-progress');
                var $result  = $('#ai-site-importer-file-result');
                var fileInput = document.getElementById('html-file');

                if (!fileInput || !fileInput.files.length) {
                    self.showResult($result, 'error', 'Please select an HTML file.');
                    return;
                }

                $btn.prop('disabled', true).addClass('loading');
                $result.hide();
                $progress.show();
                self.updateProgress($progress, 10, 'Uploading file...');

                self.uploadFile(fileInput.files[0], function (response) {
                    if (!response.success) {
                        self.showResult($result, 'error', response.data.message);
                        self.resetForm($btn, $progress);
                        return;
                    }

                    self.updateProgress($progress, 35, aiSiteImporter.i18n.importing);

                    var title = $('#file-page-title').val().trim() || response.data.title;

                    self.processImport({
                        html:          response.data.html,
                        source_url:    '',
                        page_title:    title,
                        post_status:   $('#file-post-status').val(),
                        post_author:   $('#import-author').val(),
                        css_isolation: $('input[name="css_isolation"]:checked').val() || '0'
                    }, function (result) {
                        self.handleImportResult(result, $result, $btn, $progress);
                    });

                }, function (error) {
                    self.showResult($result, 'error', error);
                    self.resetForm($btn, $progress);
                });
            });
        },

        /* ── Settings Form ──────────────────────────────── */

        bindSettingsForm: function () {
            $('#ai-site-importer-settings-form').on('submit', function (e) {
                e.preventDefault();
                var $form = $(this);
                $.post(
                    aiSiteImporter.ajaxUrl,
                    $form.serialize() + '&action=ai_site_importer_save_settings&nonce=' + aiSiteImporter.nonce,
                    function (response) {
                        if (response.success) {
                            $form.prepend('<div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>');
                        }
                    }
                );
            });
        },

        /* ── AJAX Helpers ───────────────────────────────── */

        fetchUrl: function (url, onSuccess, onError) {
            $.ajax({
                url:      aiSiteImporter.ajaxUrl,
                type:     'POST',
                dataType: 'json',
                data: {
                    action: 'ai_site_importer_fetch_url',
                    nonce:  aiSiteImporter.nonce,
                    url:    url
                },
                success: function (response) {
                    if (response.success) {
                        onSuccess(response);
                    } else {
                        onError(response.data.message);
                    }
                },
                error: function (xhr) {
                    var msg = xhr.responseJSON && xhr.responseJSON.data
                        ? xhr.responseJSON.data.message
                        : 'Network error.';
                    onError(msg);
                }
            });
        },

        uploadFile: function (file, onSuccess, onError) {
            var formData = new FormData();
            formData.append('action',   'ai_site_importer_upload_file');
            formData.append('nonce',    aiSiteImporter.nonce);
            formData.append('html_file', file);

            $.ajax({
                url:         aiSiteImporter.ajaxUrl,
                type:        'POST',
                data:        formData,
                processData: false,
                contentType: false,
                dataType:    'json',
                success: function (response) {
                    if (response.success) {
                        onSuccess(response);
                    } else {
                        onError(response.data.message);
                    }
                },
                error: function (xhr) {
                    var msg = xhr.responseJSON && xhr.responseJSON.data
                        ? xhr.responseJSON.data.message
                        : 'Upload failed.';
                    onError(msg);
                }
            });
        },

        processImport: function (data, callback) {
            data.action = 'ai_site_importer_process';
            data.nonce  = aiSiteImporter.nonce;

            $.ajax({
                url:      aiSiteImporter.ajaxUrl,
                type:     'POST',
                dataType: 'json',
                data:     data,
                success:  function (response) {
                    callback(response);
                },
                error: function (xhr) {
                    callback({
                        success: false,
                        data: { message: 'Network error during import.' }
                    });
                }
            });
        },

        /* ── UI Helpers ─────────────────────────────────── */

        handleImportResult: function (response, $result, $btn, $progress) {
            var self = this;
            if (response.success) {
                var data = response.data;
                var html = '<div class="ai-importer-success">'
                    + '<span class="dashicons dashicons-yes-alt"></span>'
                    + '<h3>' + data.message + '</h3>'
                    + '<p><strong>Post ID:</strong> ' + data.post_id + '</p>'
                    + '<p><strong>Blocks Generated:</strong> ' + data.block_count + '</p>'
                    + '<div class="ai-importer-actions">'
                    + '<a href="' + data.edit_url + '" class="button button-primary" target="_blank">'
                    + '<span class="dashicons dashicons-edit"></span> Edit in Block Editor</a>'
                    + '<a href="' + data.view_url + '" class="button" target="_blank">'
                    + '<span class="dashicons dashicons-visibility"></span> View Page</a>'
                    + '</div></div>';

                self.updateProgress($progress, 100, 'Complete!');
                $progress.delay(1000).fadeOut(300);
                $result.html(html).fadeIn(300);
            } else {
                self.showResult($result, 'error', response.data.message);
            }
            $btn.prop('disabled', false).removeClass('loading');
        },

        updateProgress: function ($el, pct, text) {
            $el.find('.progress-fill').css('width', pct + '%');
            $el.find('.progress-text').text(text || '');
        },

        showResult: function ($el, type, message) {
            var cls  = type === 'error' ? 'ai-importer-error' : 'ai-importer-success';
            var icon = type === 'error' ? 'warning' : 'yes-alt';
            $el.html(
                '<div class="' + cls + '">'
                + '<span class="dashicons dashicons-' + icon + '"></span>'
                + '<p>' + message + '</p>'
                + '</div>'
            ).fadeIn(200);
        },

        resetForm: function ($btn, $progress) {
            $btn.prop('disabled', false).removeClass('loading');
            $progress.fadeOut(200);
        }
    };

    $(document).ready(function () {
        AIImporter.init();
    });

})(jQuery);
