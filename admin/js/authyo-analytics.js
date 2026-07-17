/**
 * Authyo ChatLead - Analytics Dashboard JS
 *
 * Fetches analytics data from the REST API and renders Chart.js visualisations.
 *
 * @since   1.2.0
 * @package Authyo_ChatLead
 */

/* global Chart, authyoAnalyticsParams */
( function () {
    'use strict';

    // ----------------------------------------------------------------------
    // State
    // ----------------------------------------------------------------------
    var currentRange    = 30;
    var conversationsChart = null;
    var sourcesChart       = null;
    var tokensChart        = null;

    // WP admin theme colours
    var COLORS = {
        primary : '#2271b1',
        success : '#00a32a',
        warning : '#dba617',
        error   : '#d63638',
        purple  : '#8c00db',
        teal    : '#00a0b0',
        bg      : 'rgba(34, 113, 177, 0.12)',
    };

    // ----------------------------------------------------------------------
    // Boot
    // ----------------------------------------------------------------------
    document.addEventListener( 'DOMContentLoaded', function () {
        if ( typeof authyoAnalyticsParams === 'undefined' ) {
            return;
        }

        bindRangeButtons();
        fetchAndRender( currentRange );
    } );

    // ----------------------------------------------------------------------
    // Event binding
    // ----------------------------------------------------------------------
    function bindRangeButtons() {
        var buttons = document.querySelectorAll( '.authyo-range-btn' );
        buttons.forEach( function ( btn ) {
            btn.addEventListener( 'click', function () {
                buttons.forEach( function ( b ) { b.classList.remove( 'active' ); } );
                btn.classList.add( 'active' );
                currentRange = parseInt( btn.getAttribute( 'data-range' ), 10 ) || 30;
                fetchAndRender( currentRange );
            } );
        } );
    }

    // ----------------------------------------------------------------------
    // Data fetching
    // ----------------------------------------------------------------------
    function fetchAndRender( range ) {
        setCardsLoading( true );

        var url = authyoAnalyticsParams.restUrl + '?range=' + range;

        fetch( url, {
            headers: {
                'X-WP-Nonce'  : authyoAnalyticsParams.nonce,
                'Content-Type': 'application/json',
            },
        } )
        .then( function ( response ) {
            if ( ! response.ok ) {
                throw new Error( 'HTTP ' + response.status );
            }
            return response.json();
        } )
        .then( function ( data ) {
            if ( ! data || ! data.success ) {
                throw new Error( 'Invalid response' );
            }
            renderOverview( data.overview );
            renderConversationsChart( data.conversations_chart );
            renderSourcesChart( data.sources_chart );
            renderGapsTable( data.top_gaps );
            renderTokensChart( data.tokens_chart );
            setCardsLoading( false );
        } )
        .catch( function ( err ) {
            console.warn( 'Authyo Analytics error:', err );
            setCardsLoading( false );
        } );
    }

    // ----------------------------------------------------------------------
    // Overview cards
    // ----------------------------------------------------------------------
    function renderOverview( overview ) {
        if ( ! overview ) { return; }

        setText( 'stat-total-conversations', formatNumber( overview.total_conversations ) );
        setText( 'stat-avg-messages',        overview.avg_messages );
        setText( 'stat-fallback-rate',       overview.fallback_rate + '%' );
        setText( 'stat-lead-conversion',     overview.lead_conversion + '%' );
        setText( 'stat-satisfaction',        overview.satisfaction_rate + '%' );

        // Remove loading state from cards
        var cards = document.querySelectorAll( '.authyo-analytics-card-loading' );
        cards.forEach( function ( c ) { c.classList.remove( 'authyo-analytics-card-loading' ); } );
    }

    function setCardsLoading( loading ) {
        var cards = document.querySelectorAll( '.authyo-analytics-card' );
        cards.forEach( function ( c ) {
            if ( loading ) {
                c.classList.add( 'authyo-analytics-card-loading' );
            }
        } );
    }

    // ----------------------------------------------------------------------
    // Conversations Over Time — Line chart
    // ----------------------------------------------------------------------
    function renderConversationsChart( rows ) {
        var canvas = document.getElementById( 'authyo-chart-conversations' );
        if ( ! canvas ) { return; }

        var labels = ( rows || [] ).map( function ( r ) { return r.date; } );
        var values = ( rows || [] ).map( function ( r ) { return parseInt( r.count, 10 ) || 0; } );

        if ( conversationsChart ) {
            conversationsChart.data.labels   = labels;
            conversationsChart.data.datasets[ 0 ].data = values;
            conversationsChart.update();
            return;
        }

        conversationsChart = new Chart( canvas, {
            type: 'line',
            data: {
                labels  : labels,
                datasets: [ {
                    label          : 'Conversations',
                    data           : values,
                    borderColor    : COLORS.primary,
                    backgroundColor: COLORS.bg,
                    fill           : true,
                    tension        : 0.3,
                    pointRadius    : 3,
                    pointHoverRadius: 5,
                } ],
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { display: false },
                    tooltip: { mode: 'index', intersect: false },
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks      : { precision: 0 },
                    },
                },
            },
        } );
    }

    // ----------------------------------------------------------------------
    // Response Sources — Donut chart
    // ----------------------------------------------------------------------
    function renderSourcesChart( sources ) {
        var canvas = document.getElementById( 'authyo-chart-sources' );
        if ( ! canvas ) { return; }

        var i18n = authyoAnalyticsParams.i18n || {};
        var labels = [ i18n.parameters || 'Parameters', i18n.cache || 'Cache', i18n.ai_api || 'AI API' ];
        var values = [
            parseInt( ( sources || {} ).parameters, 10 ) || 0,
            parseInt( ( sources || {} ).cache,       10 ) || 0,
            parseInt( ( sources || {} ).ai,          10 ) || 0,
        ];

        if ( sourcesChart ) {
            sourcesChart.data.datasets[ 0 ].data = values;
            sourcesChart.update();
            return;
        }

        sourcesChart = new Chart( canvas, {
            type: 'doughnut',
            data: {
                labels  : labels,
                datasets: [ {
                    data           : values,
                    backgroundColor: [ COLORS.success, COLORS.teal, COLORS.primary ],
                    borderWidth    : 2,
                } ],
            },
            options: {
                responsive : true,
                cutout     : '65%',
                plugins    : {
                    legend  : { position: 'bottom' },
                    tooltip : {
                        callbacks: {
                            label: function ( ctx ) {
                                var total = ctx.dataset.data.reduce( function ( a, b ) { return a + b; }, 0 );
                                var pct   = total > 0 ? ( ( ctx.parsed / total ) * 100 ).toFixed( 1 ) : 0;
                                return ' ' + ctx.label + ': ' + formatNumber( ctx.parsed ) + ' (' + pct + '%)';
                            },
                        },
                    },
                },
            },
        } );
    }

    // ----------------------------------------------------------------------
    // Token Usage Trend — Area chart
    // ----------------------------------------------------------------------
    function renderTokensChart( rows ) {
        var section = document.getElementById( 'authyo-tokens-section' );
        var canvas  = document.getElementById( 'authyo-chart-tokens' );
        if ( ! canvas ) { return; }

        // Hide section if no token data at all
        if ( ! rows || rows.length === 0 ) {
            if ( section ) { section.style.display = 'none'; }
            return;
        }
        if ( section ) { section.style.display = ''; }

        var labels = rows.map( function ( r ) { return r.date; } );
        var values = rows.map( function ( r ) { return parseInt( r.tokens, 10 ) || 0; } );

        if ( tokensChart ) {
            tokensChart.data.labels   = labels;
            tokensChart.data.datasets[ 0 ].data = values;
            tokensChart.update();
            return;
        }

        tokensChart = new Chart( canvas, {
            type: 'line',
            data: {
                labels  : labels,
                datasets: [ {
                    label          : 'Tokens',
                    data           : values,
                    borderColor    : COLORS.warning,
                    backgroundColor: 'rgba(219, 166, 23, 0.15)',
                    fill           : true,
                    tension        : 0.3,
                    pointRadius    : 3,
                } ],
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { display: false },
                    tooltip: { mode: 'index', intersect: false },
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks      : {
                            callback: function ( v ) {
                                return v >= 1000 ? ( v / 1000 ).toFixed( 1 ) + 'k' : v;
                            },
                        },
                    },
                },
            },
        } );
    }

    // ----------------------------------------------------------------------
    // Top Unanswered Questions — table
    // ----------------------------------------------------------------------
    function renderGapsTable( gaps ) {
        var container = document.getElementById( 'authyo-top-gaps-table' );
        if ( ! container ) { return; }

        var i18n = authyoAnalyticsParams.i18n || {};

        if ( ! gaps || gaps.length === 0 ) {
            container.innerHTML = '<p class="description">' + escapeHtml( i18n.no_data || 'No unanswered questions recorded yet.' ) + '</p>';
            return;
        }

        var rows = gaps.map( function ( g ) {
            return '<tr>'
                + '<td>' + escapeHtml( g.question || '' ) + '</td>'
                + '<td style="text-align:center;">' + escapeHtml( String( g.count || 0 ) ) + '</td>'
                + '<td>' + escapeHtml( g.last_seen || '' ) + '</td>'
                + '</tr>';
        } ).join( '' );

        container.innerHTML = '<table class="wp-list-table widefat fixed striped authyo-analytics-gaps-table">'
            + '<thead><tr>'
            + '<th>' + escapeHtml( i18n.question  || 'Question' )   + '</th>'
            + '<th style="width:120px;text-align:center;">' + escapeHtml( i18n.count || 'Times Asked' ) + '</th>'
            + '<th style="width:160px;">' + escapeHtml( i18n.last_seen || 'Last Seen' ) + '</th>'
            + '</tr></thead>'
            + '<tbody>' + rows + '</tbody>'
            + '</table>';
    }

    // ----------------------------------------------------------------------
    // Utilities
    // ----------------------------------------------------------------------
    function setText( id, value ) {
        var el = document.getElementById( id );
        if ( el ) { el.textContent = value; }
    }

    function formatNumber( n ) {
        var num = parseInt( n, 10 ) || 0;
        return num.toLocaleString();
    }

    function escapeHtml( str ) {
        var d = document.createElement( 'div' );
        d.appendChild( document.createTextNode( str ) );
        return d.innerHTML;
    }

}() );
