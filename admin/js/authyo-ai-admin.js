(function ($) {
    'use strict';

    $(document).ready(function () {
        // ===== Model Selector (AI Settings Page) =====
        if (typeof authyoAIAdminParams !== 'undefined' && authyoAIAdminParams.models) {
            initModelSelector();
        }

        // ===== Knowledge Base Tabs =====
        $('.authyo-ai-kb-tab').on('click', function () {
            var tab = $(this).data('tab');
            $('.authyo-ai-kb-tab').removeClass('active');
            $(this).addClass('active');
            $('.authyo-ai-kb-panel').removeClass('active');
            $('#authyo-ai-kb-panel-' + tab).addClass('active');
        });

        // ===== Add Text Content =====
        $('#authyo-ai-kb-add-text').on('click', function () {
            var $btn = $(this);
            var title = $('#authyo-ai-kb-title').val().trim();
            var content = $('#authyo-ai-kb-content').val().trim();

            if (!content) {
                showStatus('Please enter some content.', 'error');
                return;
            }

            $btn.prop('disabled', true).text(authyoAIAdminParams.i18n.adding);

            $.ajax({
                url: authyoAIAdminParams.restUrl + 'knowledge-base/text',
                method: 'POST',
                headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
                data: JSON.stringify({ title: title, content: content }),
                contentType: 'application/json',
                success: function (res) {
                    $btn.prop('disabled', false).text(authyoAIAdminParams.i18n.add_to_kb || 'Add to Knowledge Base');
                    if (res.success) {
                        showStatus(res.message, 'success');
                        $('#authyo-ai-kb-title').val('');
                        $('#authyo-ai-kb-content').val('');
                        loadSources(true); // auto-expand the newest source
                    } else {
                        showStatus('Failed to add content.', 'error');
                    }
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).text(authyoAIAdminParams.i18n.add_to_kb || 'Add to Knowledge Base');
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to add content.';
                    showStatus(msg, 'error');
                }
            });
        });

        // ===== Import URL Content =====
        $('#authyo-ai-kb-add-url').on('click', function () {
            var $btn = $(this);
            var url = $('#authyo-ai-kb-url').val().trim();

            if (!url) {
                showStatus('Please enter a URL.', 'error');
                return;
            }

            $btn.prop('disabled', true).text(authyoAIAdminParams.i18n.importing);

            $.ajax({
                url: authyoAIAdminParams.restUrl + 'knowledge-base/url',
                method: 'POST',
                headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
                data: JSON.stringify({ url: url }),
                contentType: 'application/json',
                success: function (res) {
                    $btn.prop('disabled', false).text(authyoAIAdminParams.i18n.import_url || 'Import URL');
                    if (res.success) {
                        showStatus(res.message + ' Click "View Content" on the source below to see what was extracted.', 'success');
                        $('#authyo-ai-kb-url').val('');
                        loadSources(true); // auto-expand the newest source
                    } else {
                        showStatus('Failed to import URL.', 'error');
                    }
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).text(authyoAIAdminParams.i18n.import_url || 'Import URL');
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to import URL.';
                    showStatus(msg, 'error');
                }
            });
        });

        // ===== Clear All KB =====
        $('#authyo-ai-kb-clear-all').on('click', function () {
            if (!confirm(authyoAIAdminParams.i18n.confirm_clear)) {
                return;
            }

            $.ajax({
                url: authyoAIAdminParams.restUrl + 'knowledge-base/clear',
                method: 'POST',
                headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
                success: function (res) {
                    if (res.success) {
                        showStatus(res.message, 'success');
                        loadSources();
                    }
                },
                error: function () {
                    showStatus('Failed to clear knowledge base.', 'error');
                }
            });
        });

        // ===== Load Sources on Page Load =====
        if ($('#authyo-ai-kb-sources-list').length) {
            loadSources();
        }

        // ===== Load Parameters on Page Load =====
        if ($('#authyo-param-list').length) {
            loadParameters();
        }

        // ===== Add Parameter =====
        $('#authyo-param-add-btn').on('click', function () {
            var $btn = $(this);
            var name     = $('#authyo-param-name').val().trim();
            var value    = $('#authyo-param-value').val().trim();
            var keywords = $('#authyo-param-keywords').val().trim();
            var template = $('#authyo-param-template').val().trim();
            var useAI    = $('#authyo-param-ai-format').is(':checked');

            if (!name || !value || !keywords) {
                showParamStatus('Name, Value, and Trigger Keywords are required.', 'error');
                return;
            }

            $btn.prop('disabled', true).text(authyoAIAdminParams.i18n.saving || 'Saving...');

            $.ajax({
                url: authyoAIAdminParams.restUrl + 'parameters',
                method: 'POST',
                headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
                contentType: 'application/json',
                data: JSON.stringify({
                    name: name,
                    value: value,
                    trigger_keywords: keywords,
                    response_template: template,
                    use_ai_formatting: useAI ? 1 : 0,
                    is_active: 1
                }),
                success: function (res) {
                    $btn.prop('disabled', false).text('Add Parameter');
                    if (res.success) {
                        showParamStatus(res.message, 'success');
                        $('#authyo-param-name').val('');
                        $('#authyo-param-value').val('');
                        $('#authyo-param-keywords').val('');
                        $('#authyo-param-template').val('');
                        loadParameters();
                    } else {
                        showParamStatus('Failed to add parameter.', 'error');
                    }
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).text('Add Parameter');
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Failed to add parameter.';
                    showParamStatus(msg, 'error');
                }
            });
        });

        // ===== Provider change - update key help link =====
        $('#authyo-ai-provider').on('change', function () {
            updateProviderHelp($(this).val());
            updateModelOptions($(this).val());
        });

        // ===== Test AI Connection =====
        $('#authyo-ai-test-btn').on('click', function () {
            var $btn = $(this);
            var $result = $('#authyo-ai-test-result');

            $btn.prop('disabled', true).text('Testing...');
            $result.html('').css('color', '');

            $.ajax({
                url: authyoAIAdminParams.restUrl + 'test-connection',
                method: 'POST',
                headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
                contentType: 'application/json',
                data: JSON.stringify({}),
                success: function (res) {
                    $btn.prop('disabled', false).text('Test AI Connection');
                    if (res.success) {
                        $result.html('&#10004; ' + escHtml(res.message)).css('color', '#00a32a');
                    } else {
                        $result.html('&#10008; ' + escHtml(res.message)).css('color', '#d63638');
                    }
                },
                error: function (xhr) {
                    $btn.prop('disabled', false).text('Test AI Connection');
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Connection test failed.';
                    $result.html('&#10008; ' + escHtml(msg)).css('color', '#d63638');
                }
            });
        });
    });

    /**
     * Initialize model selector based on current provider.
     */
    function initModelSelector() {
        var provider = typeof authyoAICurrentProvider !== 'undefined' ? authyoAICurrentProvider : 'openai';
        var currentModel = typeof authyoAICurrentModel !== 'undefined' ? authyoAICurrentModel : '';

        updateModelOptions(provider, currentModel);
        updateProviderHelp(provider);
    }

    /**
     * Update model dropdown based on selected provider.
     */
    function updateModelOptions(provider, selectedModel) {
        var $select = $('#authyo-ai-model');
        if (!$select.length || !authyoAIAdminParams.models) return;

        $select.empty();

        var models = authyoAIAdminParams.models[provider] || {};
        $.each(models, function (id, name) {
            var $opt = $('<option>').val(id).text(name);
            if (id === selectedModel) {
                $opt.prop('selected', true);
            }
            $select.append($opt);
        });
    }

    /**
     * Update API key help link based on provider.
     */
    function updateProviderHelp(provider) {
        var $link = $('#authyo-ai-key-link');
        if (!$link.length) return;

        var links = {
            'openai':   { url: 'https://platform.openai.com/api-keys', label: 'OpenAI Dashboard' },
            'claude':   { url: 'https://console.anthropic.com/settings/keys', label: 'Anthropic Console' },
            'gemini':   { url: 'https://aistudio.google.com/apikey', label: 'Google AI Studio' },
            'mistral':  { url: 'https://console.mistral.ai/api-keys/', label: 'Mistral Console' },
            'deepseek': { url: 'https://platform.deepseek.com/api_keys', label: 'DeepSeek Platform' },
            'groq':     { url: 'https://console.groq.com/keys', label: 'Groq Console' },
            'cohere':   { url: 'https://dashboard.cohere.com/api-keys', label: 'Cohere Dashboard' }
        };

        var info = links[provider] || links['openai'];
        $link.attr('href', info.url).text(info.label);
    }

    /**
     * Load and render KB sources.
     */
    function loadSources(autoExpandFirst) {
        var $list = $('#authyo-ai-kb-sources-list');
        if (!$list.length) return;

        $list.html('<p class="authyo-ai-kb-loading">Loading sources...</p>');

        $.ajax({
            url: authyoAIAdminParams.restUrl + 'knowledge-base',
            method: 'GET',
            headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
            success: function (res) {
                // Render summary dashboard
                renderKBDashboard(res);

                if (!res.success || !res.sources || res.sources.length === 0) {
                    $list.html('<p class="authyo-ai-kb-empty">No content in the knowledge base yet. Add text or import a URL above.</p>');
                    $('#authyo-ai-kb-count').text('0 chunks');
                    return;
                }

                $('#authyo-ai-kb-count').text(res.total_chunks + ' chunks');

                var html = '';
                res.sources.forEach(function (source) {
                    var typeClass = 'type-' + source.source_type;
                    var typeLabel = source.source_type === 'url' ? 'URL' : 'Text';
                    var refHtml = '';
                    if (source.source_ref) {
                        refHtml = '<span title="' + escAttr(source.source_ref) + '">&#128279; ' + truncate(source.source_ref, 40) + '</span>';
                    }

                    html += '<div class="authyo-ai-kb-source-item" data-source-id="' + escAttr(source.source_id) + '">';
                    html += '  <div class="authyo-ai-kb-source-info">';
                    html += '    <div class="authyo-ai-kb-source-title">' + escHtml(source.source_title) + '</div>';
                    html += '    <div class="authyo-ai-kb-source-meta">';
                    html += '      <span class="authyo-ai-kb-source-type ' + typeClass + '">' + typeLabel + '</span>';
                    html += '      <span>' + source.chunk_count + ' chunks</span>';
                    html += '      <span>' + source.total_words + ' words</span>';
                    html += '      ' + refHtml;
                    html += '    </div>';
                    html += '  </div>';
                    html += '  <div class="authyo-ai-kb-source-actions">';
                    html += '    <button class="button authyo-ai-kb-view-source" data-source-id="' + escAttr(source.source_id) + '">View Content</button>';
                    html += '    <button class="button button-link-delete authyo-ai-kb-delete-source" data-source-id="' + escAttr(source.source_id) + '">Delete</button>';
                    html += '  </div>';
                    html += '</div>';
                    // Content preview panel (hidden by default)
                    html += '<div class="authyo-ai-kb-content-preview" id="authyo-ai-kb-preview-' + escAttr(source.source_id) + '" style="display:none;"></div>';
                });

                $list.html(html);

                // Bind View Content buttons
                $('.authyo-ai-kb-view-source').on('click', function () {
                    var $btn = $(this);
                    var sourceId = $btn.data('source-id');
                    var $preview = $('#authyo-ai-kb-preview-' + sourceId);

                    // Toggle visibility
                    if ($preview.is(':visible')) {
                        $preview.slideUp(200);
                        $btn.text('View Content');
                        return;
                    }

                    // If already loaded, just show
                    if ($preview.data('loaded')) {
                        $preview.slideDown(200);
                        $btn.text('Hide Content');
                        return;
                    }

                    // Fetch chunks from API
                    $btn.prop('disabled', true).text('Loading...');

                    $.ajax({
                        url: authyoAIAdminParams.restUrl + 'knowledge-base/' + sourceId + '/chunks',
                        method: 'GET',
                        headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
                        success: function (res) {
                            $btn.prop('disabled', false).text('Hide Content');

                            if (!res.success || !res.chunks || res.chunks.length === 0) {
                                $preview.html('<div class="authyo-ai-kb-preview-empty">No content found for this source.</div>');
                            } else {
                                var previewHtml = '<div class="authyo-ai-kb-preview-header">';
                                previewHtml += '<span class="authyo-ai-kb-preview-info">' + res.chunks.length + ' chunks &middot; Showing all indexed content</span>';
                                previewHtml += '</div>';
                                previewHtml += '<div class="authyo-ai-kb-preview-content">';

                                // Show full combined text
                                previewHtml += '<div class="authyo-ai-kb-preview-full">';
                                var fullText = '';
                                res.chunks.forEach(function (chunk) {
                                    fullText += chunk.content + '\n\n';
                                });
                                previewHtml += escHtml(fullText.trim());
                                previewHtml += '</div>';

                                // Show individual chunks (collapsed by default)
                                previewHtml += '<details class="authyo-ai-kb-chunks-detail">';
                                previewHtml += '<summary class="authyo-ai-kb-chunks-summary">View individual chunks (' + res.chunks.length + ')</summary>';
                                previewHtml += '<div class="authyo-ai-kb-chunks-list">';
                                res.chunks.forEach(function (chunk) {
                                    previewHtml += '<div class="authyo-ai-kb-chunk-item">';
                                    previewHtml += '<div class="authyo-ai-kb-chunk-header">';
                                    previewHtml += '<span class="authyo-ai-kb-chunk-badge">Chunk ' + (chunk.chunk_index + 1) + '</span>';
                                    previewHtml += '<span class="authyo-ai-kb-chunk-words">' + chunk.word_count + ' words</span>';
                                    previewHtml += '</div>';
                                    previewHtml += '<div class="authyo-ai-kb-chunk-text">' + escHtml(chunk.content) + '</div>';
                                    previewHtml += '</div>';
                                });
                                previewHtml += '</div></details>';

                                previewHtml += '</div>';
                                $preview.html(previewHtml);
                            }

                            $preview.data('loaded', true).slideDown(200);
                        },
                        error: function () {
                            $btn.prop('disabled', false).text('View Content');
                            showStatus('Failed to load content.', 'error');
                        }
                    });
                });

                // Bind delete buttons
                $('.authyo-ai-kb-delete-source').on('click', function () {
                    var sourceId = $(this).data('source-id');
                    if (!confirm(authyoAIAdminParams.i18n.confirm_delete)) return;

                    var $btn = $(this);
                    $btn.prop('disabled', true).text(authyoAIAdminParams.i18n.deleting);

                    $.ajax({
                        url: authyoAIAdminParams.restUrl + 'knowledge-base/' + sourceId,
                        method: 'DELETE',
                        headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
                        success: function (res) {
                            if (res.success) {
                                showStatus('Source deleted.', 'success');
                                loadSources();
                            }
                        },
                        error: function () {
                            $btn.prop('disabled', false).text(authyoAIAdminParams.i18n.delete_label || 'Delete');
                            showStatus('Failed to delete source.', 'error');
                        }
                    });
                });

                // Auto-expand the first (newest) source's content after adding
                if (autoExpandFirst && res.sources.length > 0) {
                    setTimeout(function () {
                        $('.authyo-ai-kb-view-source').first().trigger('click');
                    }, 300);
                }
            },
            error: function () {
                $list.html('<p class="authyo-ai-kb-empty">Failed to load sources.</p>');
            }
        });
    }

    /**
     * Show a status message.
     */
    function showStatus(message, type) {
        var $status = $('#authyo-ai-kb-status');
        $status.removeClass('success error info').addClass(type).text(message).show();
        setTimeout(function () {
            $status.fadeOut();
        }, 5000);
    }

    /**
     * Escape HTML for safe insertion.
     */
    function escHtml(str) {
        var div = document.createElement('div');
        div.textContent = str || '';
        return div.innerHTML;
    }

    /**
     * Escape for HTML attributes.
     */
    function escAttr(str) {
        return escHtml(str).replace(/"/g, '&quot;');
    }

    /**
     * Truncate a string.
     */
    function truncate(str, max) {
        return str && str.length > max ? str.substring(0, max) + '...' : (str || '');
    }

    /**
     * Render the KB summary dashboard on the Knowledge Base page.
     */
    function renderKBDashboard(res) {
        var $dash = $('#authyo-ai-kb-dashboard');
        if (!$dash.length) return;

        var stats = res.stats || {};
        var sources = res.sources || [];

        if (!sources.length || !stats.total_sources) {
            // Empty state
            $dash.html(
                '<div class="authyo-ai-kb-summary-empty">' +
                '  <div class="authyo-ai-kb-summary-empty-icon">&#128218;</div>' +
                '  <div class="authyo-ai-kb-summary-empty-title">Knowledge base is empty</div>' +
                '  <div class="authyo-ai-kb-summary-empty-desc">Add text content or import a webpage URL below to train your AI chatbot.</div>' +
                '</div>'
            ).show();
            return;
        }

        var textCount = stats.sources_by_type && stats.sources_by_type.text ? stats.sources_by_type.text : 0;
        var urlCount = stats.sources_by_type && stats.sources_by_type.url ? stats.sources_by_type.url : 0;

        // Approximate pages: assume ~500 words per page
        var approxPages = Math.max(1, Math.round(stats.total_words / 500));

        var html = '<div class="authyo-ai-kb-summary">';
        html += '  <div class="authyo-ai-kb-summary-title">Knowledge Base Overview</div>';
        html += '  <div class="authyo-ai-kb-stat-cards">';

        // Total Sources
        html += '    <div class="authyo-ai-kb-stat">';
        html += '      <div class="authyo-ai-kb-stat-number">' + stats.total_sources + '</div>';
        html += '      <div class="authyo-ai-kb-stat-label">Sources</div>';
        html += '    </div>';

        // Total Words
        html += '    <div class="authyo-ai-kb-stat">';
        html += '      <div class="authyo-ai-kb-stat-number">' + formatNumber(stats.total_words) + '</div>';
        html += '      <div class="authyo-ai-kb-stat-label">Words Indexed</div>';
        html += '    </div>';

        // Total Chunks
        html += '    <div class="authyo-ai-kb-stat">';
        html += '      <div class="authyo-ai-kb-stat-number">' + stats.total_chunks + '</div>';
        html += '      <div class="authyo-ai-kb-stat-label">Chunks</div>';
        html += '    </div>';

        // Approx Pages
        html += '    <div class="authyo-ai-kb-stat">';
        html += '      <div class="authyo-ai-kb-stat-number">~' + approxPages + '</div>';
        html += '      <div class="authyo-ai-kb-stat-label">Pages Worth</div>';
        html += '    </div>';

        html += '  </div>';

        // Footer with breakdown
        html += '  <div class="authyo-ai-kb-summary-footer">';
        html += '    <span>';
        var parts = [];
        if (textCount > 0) parts.push(textCount + ' text ' + (textCount === 1 ? 'entry' : 'entries'));
        if (urlCount > 0) parts.push(urlCount + ' web ' + (urlCount === 1 ? 'page' : 'pages'));
        html += parts.join(' &middot; ');
        html += '    </span>';

        if (stats.newest_entry) {
            var d = new Date(stats.newest_entry);
            html += '    <span>Last updated: ' + d.toLocaleDateString() + ' ' + d.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'}) + '</span>';
        }
        html += '  </div>';

        html += '</div>';

        $dash.html(html).show();
    }

    /**
     * Format a number with commas.
     */
    function formatNumber(num) {
        if (!num) return '0';
        return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    /**
     * Load and render Parameters list.
     */
    function loadParameters() {
        var $list = $('#authyo-param-list');
        if (!$list.length) return;

        $list.html('<p class="authyo-ai-kb-loading">Loading parameters...</p>');

        $.ajax({
            url: authyoAIAdminParams.restUrl + 'parameters',
            method: 'GET',
            headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
            success: function (res) {
                if (!res.success || !res.parameters || res.parameters.length === 0) {
                    $list.html('<p class="authyo-ai-kb-empty">No parameters defined yet. Add your first parameter above.</p>');
                    return;
                }

                var html = '';
                res.parameters.forEach(function (param) {
                    var statusClass = param.is_active == 1 ? 'type-text' : '';
                    var statusLabel = param.is_active == 1 ? 'Active' : 'Inactive';
                    var aiLabel = param.use_ai_formatting == 1 ? ' &middot; AI Formatted' : ' &middot; Raw';

                    html += '<div class="authyo-ai-kb-source-item" data-param-id="' + param.id + '">';
                    html += '  <div class="authyo-ai-kb-source-info">';
                    html += '    <div class="authyo-ai-kb-source-title">' + escHtml(param.name) + '</div>';
                    html += '    <div class="authyo-ai-kb-source-meta">';
                    html += '      <span class="authyo-ai-kb-source-type ' + statusClass + '">' + statusLabel + '</span>';
                    html += '      <span>' + escHtml(param.hit_count) + ' hits</span>';
                    html += '      <span>Keywords: ' + escHtml(truncate(param.trigger_keywords, 50)) + '</span>';
                    html += '      <span>' + aiLabel + '</span>';
                    html += '    </div>';
                    html += '    <div style="margin-top:4px;font-size:12px;color:#50575e;">';
                    html += '      <strong>Value:</strong> ' + escHtml(truncate(param.value, 100));
                    html += '    </div>';
                    html += '  </div>';
                    html += '  <div class="authyo-ai-kb-source-actions">';
                    if (param.is_active == 1) {
                        html += '    <button class="button authyo-param-toggle" data-id="' + param.id + '" data-active="0">Disable</button>';
                    } else {
                        html += '    <button class="button authyo-param-toggle" data-id="' + param.id + '" data-active="1">Enable</button>';
                    }
                    html += '    <button class="button button-link-delete authyo-param-delete" data-id="' + param.id + '">Delete</button>';
                    html += '  </div>';
                    html += '</div>';
                });

                $list.html(html);

                // Toggle active/inactive
                $('.authyo-param-toggle').on('click', function () {
                    var $btn = $(this);
                    var id = $btn.data('id');
                    var newActive = $btn.data('active');

                    $.ajax({
                        url: authyoAIAdminParams.restUrl + 'parameters/' + id,
                        method: 'PUT',
                        headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
                        contentType: 'application/json',
                        data: JSON.stringify({ is_active: newActive }),
                        success: function () { loadParameters(); }
                    });
                });

                // Delete
                $('.authyo-param-delete').on('click', function () {
                    if (!confirm(authyoAIAdminParams.i18n.confirm_delete)) return;
                    var id = $(this).data('id');

                    $.ajax({
                        url: authyoAIAdminParams.restUrl + 'parameters/' + id,
                        method: 'DELETE',
                        headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
                        success: function () {
                            showParamStatus('Parameter deleted.', 'success');
                            loadParameters();
                        }
                    });
                });
            },
            error: function () {
                $list.html('<p class="authyo-ai-kb-empty">Failed to load parameters.</p>');
            }
        });
    }

    /**
     * Show parameter status message.
     */
    function showParamStatus(message, type) {
        var $status = $('#authyo-param-status');
        $status.removeClass('success error info').addClass(type).text(message).show();
        setTimeout(function () { $status.fadeOut(); }, 5000);
    }

    // ===================================================================
    // CHAT RECORDS
    // ===================================================================

    var chatRecordsPage = 1;

    // Init on page load
    if ($('#authyo-chat-records-table').length) {
        loadChatRecords(1);

        $('#authyo-cr-filter').on('click', function () {
            loadChatRecords(1);
        });
    }

    /**
     * Load and render chat records.
     */
    function loadChatRecords(page) {
        chatRecordsPage = page || 1;
        var $table = $('#authyo-chat-records-table');
        $table.html('<p class="authyo-ai-kb-loading">Loading chat records...</p>');

        var params = 'page=' + chatRecordsPage + '&per_page=15';
        var search = $('#authyo-cr-search').val();
        if (search) params += '&search=' + encodeURIComponent(search);
        var dateFrom = $('#authyo-cr-from').val();
        if (dateFrom) params += '&date_from=' + dateFrom;
        var dateTo = $('#authyo-cr-to').val();
        if (dateTo) params += '&date_to=' + dateTo;
        if ($('#authyo-cr-fallback').is(':checked')) params += '&has_fallback=1';
        if ($('#authyo-cr-leads').is(':checked')) params += '&has_lead=1';

        $.ajax({
            url: authyoAIAdminParams.restUrl + 'conversations?' + params,
            method: 'GET',
            headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
            success: function (res) {
                if (!res.success || !res.conversations || res.conversations.length === 0) {
                    $table.html('<p class="authyo-ai-kb-empty">No chat records found.</p>');
                    $('#authyo-cr-pagination').empty();
                    return;
                }

                var html = '<table class="wp-list-table widefat fixed striped" style="margin-top:10px;">';
                html += '<thead><tr>';
                html += '<th style="width:40px;">#</th>';
                html += '<th>Session</th>';
                html += '<th>IP</th>';
                html += '<th>Page</th>';
                html += '<th style="width:50px;">Msgs</th>';
                html += '<th style="width:70px;">Fallback</th>';
                html += '<th style="width:50px;">Lead</th>';
                html += '<th style="width:60px;">Rating</th>';
                html += '<th>Date</th>';
                html += '<th style="width:140px;">Actions</th>';
                html += '</tr></thead><tbody>';

                res.conversations.forEach(function (conv) {
                    var sessionShort = (conv.session_id || '').substring(0, 16) + '...';
                    var pageUrl = conv.visitor_page ? truncate(conv.visitor_page, 30) : '-';
                    var fallbackBadge = conv.has_fallback == 1
                        ? '<span class="authyo-cr-badge authyo-cr-badge-fallback">Yes</span>'
                        : '<span class="authyo-cr-badge authyo-cr-badge-none">No</span>';
                    var leadBadge = conv.has_lead == 1
                        ? '<span class="authyo-cr-badge authyo-cr-badge-lead">Yes</span>'
                        : '-';
                    var ratingIcon = conv.rating === null || conv.rating === ''
                        ? '-'
                        : (conv.rating == 1 ? '&#128077;' : '&#128078;');
                    var dateStr = conv.created_at ? conv.created_at.substring(0, 16).replace('T', ' ') : '-';

                    html += '<tr>';
                    html += '<td>' + conv.id + '</td>';
                    html += '<td title="' + escAttr(conv.session_id || '') + '"><code style="font-size:11px;">' + escHtml(sessionShort) + '</code></td>';
                    html += '<td>' + escHtml(conv.visitor_ip || '-') + '</td>';
                    html += '<td title="' + escAttr(conv.visitor_page || '') + '">' + escHtml(pageUrl) + '</td>';
                    html += '<td>' + (conv.message_count || 0) + '</td>';
                    html += '<td>' + fallbackBadge + '</td>';
                    html += '<td>' + leadBadge + '</td>';
                    html += '<td>' + ratingIcon + '</td>';
                    html += '<td>' + escHtml(dateStr) + '</td>';
                    html += '<td>';
                    html += '<button class="button button-small authyo-cr-view" data-id="' + conv.id + '">View</button> ';
                    html += '<button class="button button-small button-link-delete authyo-cr-delete" data-id="' + conv.id + '">Delete</button>';
                    html += '</td>';
                    html += '</tr>';
                    // Transcript panel (hidden)
                    html += '<tr class="authyo-cr-transcript-row" id="authyo-cr-transcript-' + conv.id + '" style="display:none;">';
                    html += '<td colspan="10"><div class="authyo-cr-transcript-panel"></div></td>';
                    html += '</tr>';
                });

                html += '</tbody></table>';
                $table.html(html);

                // Pagination
                var totalPages = Math.ceil((res.total || 0) / 15);
                renderPagination(totalPages);

                // Bind View buttons
                $('.authyo-cr-view').on('click', function () {
                    var $btn = $(this);
                    var id = $btn.data('id');
                    var $row = $('#authyo-cr-transcript-' + id);

                    if ($row.is(':visible')) {
                        $row.hide();
                        $btn.text('View');
                        return;
                    }

                    if ($row.data('loaded')) {
                        $row.show();
                        $btn.text('Hide');
                        return;
                    }

                    $btn.prop('disabled', true).text('Loading...');

                    $.ajax({
                        url: authyoAIAdminParams.restUrl + 'conversations/' + id,
                        method: 'GET',
                        headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
                        success: function (res) {
                            $btn.prop('disabled', false).text('Hide');

                            if (!res.success || !res.conversation) {
                                $row.find('.authyo-cr-transcript-panel').html('<p>Failed to load.</p>');
                            } else {
                                var msgs = res.conversation.messages_parsed || [];
                                var tHtml = '<div class="authyo-cr-transcript">';
                                msgs.forEach(function (m) {
                                    var cls = m.role === 'user' ? 'authyo-cr-msg-user' : 'authyo-cr-msg-bot';
                                    var label = m.role === 'user' ? 'Visitor' : 'Bot';
                                    tHtml += '<div class="authyo-cr-msg ' + cls + '">';
                                    tHtml += '<div class="authyo-cr-msg-label">' + label + '</div>';
                                    tHtml += '<div class="authyo-cr-msg-text">' + escHtml(m.content || '') + '</div>';
                                    tHtml += '</div>';
                                });
                                if (msgs.length === 0) {
                                    tHtml += '<p style="color:#787c82;text-align:center;">No messages recorded.</p>';
                                }
                                tHtml += '</div>';
                                $row.find('.authyo-cr-transcript-panel').html(tHtml);
                            }

                            $row.data('loaded', true).show();
                        },
                        error: function () {
                            $btn.prop('disabled', false).text('View');
                        }
                    });
                });

                // Bind Delete buttons
                $('.authyo-cr-delete').on('click', function () {
                    if (!confirm(authyoAIAdminParams.i18n.confirm_delete)) return;
                    var id = $(this).data('id');

                    $.ajax({
                        url: authyoAIAdminParams.restUrl + 'conversations/' + id,
                        method: 'DELETE',
                        headers: { 'X-WP-Nonce': authyoAIAdminParams.nonce },
                        success: function () { loadChatRecords(chatRecordsPage); }
                    });
                });
            },
            error: function () {
                $table.html('<p class="authyo-ai-kb-empty">Failed to load chat records.</p>');
            }
        });
    }

    /**
     * Render pagination buttons.
     */
    function renderPagination(totalPages) {
        var $pag = $('#authyo-cr-pagination');
        if (totalPages <= 1) { $pag.empty(); return; }

        var html = '';
        if (chatRecordsPage > 1) {
            html += '<button class="button authyo-cr-page" data-page="' + (chatRecordsPage - 1) + '">&laquo; Prev</button> ';
        }
        html += '<span style="margin:0 10px;">Page ' + chatRecordsPage + ' of ' + totalPages + '</span>';
        if (chatRecordsPage < totalPages) {
            html += ' <button class="button authyo-cr-page" data-page="' + (chatRecordsPage + 1) + '">Next &raquo;</button>';
        }
        $pag.html(html);

        $('.authyo-cr-page').on('click', function () {
            loadChatRecords($(this).data('page'));
        });
    }

})(jQuery);
