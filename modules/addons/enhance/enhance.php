<?php

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

use WHMCS\Database\Capsule;

require_once __DIR__ . '/lib/Helper.php';

function enhance_config()
{
    return [
        'name' => 'Enhance',
        'description' => 'Dashboard for Enhance hosting control panel - view clusters, groups, servers, and packages.',
        'version' => '1.1.0',
        'author' => 'Enhance',
        'language' => 'english',
        'fields' => [],
    ];
}

function enhance_activate()
{
    return ['status' => 'success', 'description' => 'Enhance Dashboard activated. Access via Addons > Enhance.'];
}

function enhance_deactivate()
{
    return ['status' => 'success', 'description' => 'Enhance Dashboard deactivated.'];
}

function enhance_output($vars)
{
    $action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';

    if ($action && strpos($action, 'get_') === 0) {
        handleAjax($action);
        return;
    }

    renderDashboard($vars);
}

function getServerConfig()
{
    $rows = Capsule::table('tblservers')
        ->where('type', 'enhance')
        ->where('active', 1)
        ->get();

    return $rows;
}

function handleAjax($action)
{
    header('Content-Type: application/json');

    $serverRows = getServerConfig();
    if ($serverRows->isEmpty()) {
        echo json_encode(['error' => 'No active Enhance server configured in WHMCS.']);
        exit;
    }

    $allData = [];
    $error = null;
    foreach ($serverRows as $row) {
        try {
            $data = \EnhanceAddon\DashboardData::fromServerConfig($row);
        } catch (\Exception $e) {
            $error = 'Failed to connect to ' . $row->name . ': ' . $e->getMessage();
            continue;
        }

        try {
            switch ($action) {
                case 'get_clusters':
                    $allData = array_merge($allData, $data->getClusters());
                    break;
                case 'get_groups':
                    $allData = array_merge($allData, $data->getGroups());
                    break;
                case 'get_appservers':
                    $allData = array_merge($allData, $data->getAppServers());
                    break;
                case 'get_dbservers':
                    $allData = array_merge($allData, $data->getDbServers());
                    break;
                case 'get_emailservers':
                    $allData = array_merge($allData, $data->getEmailServers());
                    break;
                case 'get_backupservers':
                    $allData = array_merge($allData, $data->getBackupServers());
                    break;
                case 'get_packages':
                    $allData = array_merge($allData, $data->getPackages());
                    break;
                default:
                    echo json_encode(['error' => 'Unknown action']);
                    exit;
            }
        } catch (\Exception $e) {
            $error = $row->name . ': ' . $e->getMessage();
        }
    }

    if (empty($allData) && $error) {
        echo json_encode(['error' => $error]);
        exit;
    }

    echo json_encode($allData);
    exit;
}

function renderDashboard($vars)
{
    $modulelink = $vars['modulelink'];

    $serverRows = getServerConfig();
    if ($serverRows->isEmpty()) {
        echo '<div class="alert alert-danger">';
        echo '<strong>No Enhance server found.</strong> ';
        echo 'Please configure an Enhance server in <em>System Settings > Servers</em> with type "Enhance" before using this dashboard.';
        echo '</div>';
        return;
    }

    $tabs = [
        'clusters' => 'Clusters',
        'groups' => 'Groups',
        'appservers' => 'Application Servers',
        'dbservers' => 'Database Servers',
        'emailservers' => 'Email Servers',
        'backupservers' => 'Backup Servers',
        'packages' => 'Packages',
    ];

    $activeTab = isset($_GET['tab']) && isset($tabs[$_GET['tab']]) ? $_GET['tab'] : 'clusters';

    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><h3 class="panel-title"><img src="https://enhance.com/docs/images/enhance_logo.svg" alt="Enhance" style="height:24px;vertical-align:middle;margin-right:8px;"> Enhance Dashboard</h3></div>';
    echo '<div class="panel-body">';

    echo '<ul class="nav nav-tabs" id="enhanceTabs" role="tablist">';
    foreach ($tabs as $key => $label) {
        $active = ($key === $activeTab) ? ' active' : '';
        echo '<li role="presentation" class="nav-item' . $active . '">';
        echo '<a class="nav-link' . $active . '" href="#tab-' . $key . '" data-tab="' . $key . '" data-toggle="tab">' . htmlspecialchars($label) . '</a>';
        echo '</li>';
    }
    echo '</ul>';

    echo '<div class="tab-content" style="margin-top:20px;">';
    foreach ($tabs as $key => $label) {
        $active = ($key === $activeTab) ? ' active in' : '';
        echo '<div role="tabpanel" class="tab-pane' . $active . '" id="tab-' . $key . '">';
        echo '<div id="content-' . $key . '">';
        echo '<p class="text-muted"><i class="fas fa-spinner fa-spin"></i> Loading...</p>';
        echo '</div>';
        echo '</div>';
    }
    echo '</div>';

    echo '</div>';
    echo '</div>';
    ?>
<script>
jQuery(document).ready(function($) {
    var loading = {};

    function loadTab(tab) {
        if (loading[tab]) return;
        loading[tab] = true;

        var $content = $('#content-' + tab);
        if ($content.data('loaded')) return;

        $content.html('<p class="text-muted"><i class="fas fa-spinner fa-spin"></i> Loading...</p>');

        $.get('<?php echo $modulelink; ?>', {
            action: 'get_' + tab
        }, function(response) {
            if (response.error) {
                $content.html('<div class="alert alert-danger">' + response.error + '</div>');
                return;
            }
            renderTab(tab, response, $content);
            $content.data('loaded', true);
        }, 'json').fail(function(jqXHR) {
            $content.html('<div class="alert alert-danger">Request failed: ' + jqXHR.status + ' ' + jqXHR.statusText + '</div>');
        });
    }

    function renderTab(tab, data, $content) {
        var html = '';

        switch (tab) {
            case 'clusters':
                html = renderClusters(data);
                break;
            case 'groups':
                html = renderGroups(data);
                break;
            case 'appservers':
                html = renderAppServers(data);
                break;
            case 'dbservers':
                html = renderDbServers(data);
                break;
            case 'emailservers':
                html = renderEmailServers(data);
                break;
            case 'backupservers':
                html = renderBackupServers(data);
                break;
            case 'packages':
                html = renderPackages(data);
                break;
        }

        $content.html(html);
    }

    function renderClusters(items) {
        if (!items || items.length === 0) return '<div class="alert alert-info">No clusters found.</div>';
        var h = '<div class="table-responsive"><table class="table table-striped"><thead><tr>';
        h += '<th>Cluster Name</th><th>Master Node Name</th><th>Master Node Domain</th><th>Master Node IP</th>';
        h += '</tr></thead><tbody>';
        $.each(items, function(i, c) {
            h += '<tr>';
            h += '<td>' + esc(c.cluster_name) + '</td>';
            h += '<td>' + esc(c.master_name) + '</td>';
            h += '<td>' + esc(c.master_domain) + '</td>';
            h += '<td>' + esc(c.master_ip) + '</td>';
            h += '</tr>';
        });
        h += '</tbody></table></div>';
        return h;
    }

    function renderGroups(items) {
        if (!items || items.length === 0) return '<div class="alert alert-info">No groups found.</div>';
        var h = '<div class="table-responsive"><table class="table table-striped"><thead><tr>';
        h += '<th>Cluster</th><th>Group Name</th><th>Group ID (UUID)</th><th>Number of Servers</th><th>Number of Hosts</th>';
        h += '</tr></thead><tbody>';
        $.each(items, function(i, g) {
            h += '<tr>';
            h += '<td>' + esc(g.cluster) + '</td>';
            h += '<td>' + esc(g.group_name) + '</td>';
            h += '<td><code>' + esc(g.group_id) + '</code></td>';
            h += '<td>' + g.num_servers + '</td>';
            h += '<td>' + g.num_hosts + '</td>';
            h += '</tr>';
        });
        h += '</tbody></table></div>';
        return h;
    }

    function renderAppServers(items) {
        if (!items || items.length === 0) return '<div class="alert alert-info">No application servers found.</div>';
        var h = '<div class="table-responsive"><table class="table table-striped"><thead><tr>';
        h += '<th>Cluster</th><th>Group</th><th>Node Name</th><th>Node IP</th><th>Number of Accounts</th>';
        h += '</tr></thead><tbody>';
        $.each(items, function(i, s) {
            h += '<tr>';
            h += '<td>' + esc(s.cluster) + '</td>';
            h += '<td>' + esc(s.group) + '</td>';
            h += '<td>' + esc(s.node_name) + '</td>';
            h += '<td>' + esc(s.node_ip) + '</td>';
            h += '<td>' + s.num_accounts + '</td>';
            h += '</tr>';
        });
        h += '</tbody></table></div>';
        return h;
    }

    function renderDbServers(items) {
        if (!items || items.length === 0) return '<div class="alert alert-info">No database servers found.</div>';
        var h = '<div class="table-responsive"><table class="table table-striped"><thead><tr>';
        h += '<th>Cluster</th><th>Group</th><th>Node Name</th><th>Node IP</th><th>Number of Databases</th>';
        h += '</tr></thead><tbody>';
        $.each(items, function(i, s) {
            h += '<tr>';
            h += '<td>' + esc(s.cluster) + '</td>';
            h += '<td>' + esc(s.group) + '</td>';
            h += '<td>' + esc(s.node_name) + '</td>';
            h += '<td>' + esc(s.node_ip) + '</td>';
            h += '<td>' + s.num_databases + '</td>';
            h += '</tr>';
        });
        h += '</tbody></table></div>';
        return h;
    }

    function renderEmailServers(items) {
        if (!items || items.length === 0) return '<div class="alert alert-info">No email servers found.</div>';
        var h = '<div class="table-responsive"><table class="table table-striped"><thead><tr>';
        h += '<th>Cluster</th><th>Group</th><th>Node Name</th><th>Node IP</th><th>Number of Domains</th><th>Number of Mail Accounts</th>';
        h += '</tr></thead><tbody>';
        $.each(items, function(i, s) {
            h += '<tr>';
            h += '<td>' + esc(s.cluster) + '</td>';
            h += '<td>' + esc(s.group) + '</td>';
            h += '<td>' + esc(s.node_name) + '</td>';
            h += '<td>' + esc(s.node_ip) + '</td>';
            h += '<td>' + s.num_domains + '</td>';
            h += '<td>' + s.num_mail_accounts + '</td>';
            h += '</tr>';
        });
        h += '</tbody></table></div>';
        return h;
    }

    function renderBackupServers(items) {
        if (!items || items.length === 0) return '<div class="alert alert-info">No backup servers found.</div>';
        var h = '<div class="table-responsive"><table class="table table-striped"><thead><tr>';
        h += '<th>Cluster</th><th>Group</th><th>Node Name</th><th>Node IP</th>';
        h += '</tr></thead><tbody>';
        $.each(items, function(i, s) {
            h += '<tr>';
            h += '<td>' + esc(s.cluster) + '</td>';
            h += '<td>' + esc(s.group) + '</td>';
            h += '<td>' + esc(s.node_name) + '</td>';
            h += '<td>' + esc(s.node_ip) + '</td>';
            h += '</tr>';
        });
        h += '</tbody></table></div>';
        return h;
    }

    function renderPackages(items) {
        if (!items || items.length === 0) return '<div class="alert alert-info">No packages found.</div>';
        var h = '<div class="table-responsive"><table class="table table-striped"><thead><tr>';
        h += '<th>Package Name</th><th>Subscribers</th><th>Customers</th><th>vCPUs</th><th>Memory (MB)</th><th>Swap</th><th>I/O (IOPS)</th><th>I/O (BW)</th><th>NProc</th><th>PHP</th><th>Redis</th>';
        h += '</tr></thead><tbody>';
        $.each(items, function(i, p) {
            h += '<tr>';
            h += '<td>' + esc(p.name) + '</td>';
            h += '<td>' + p.subscribers + '</td>';
            h += '<td>' + p.customers + '</td>';
            h += '<td>' + p.virtualCpus + '</td>';
            h += '<td>' + p.memoryLimit + '</td>';
            h += '<td>' + p.swapLimit + '</td>';
            h += '<td>' + p.iops + '</td>';
            h += '<td>' + p.ioBandwidth + '</td>';
            h += '<td>' + p.nproc + '</td>';
            h += '<td>' + esc(p.defaultPhpVersion) + '</td>';
            h += '<td>' + (p.redisAllowed ? 'Yes' : 'No') + '</td>';
            h += '</tr>';
        });
        h += '</tbody></table></div>';
        return h;
    }

    function esc(s) {
        if (s === null || s === undefined) return '';
        return $('<span>').text(s).html();
    }

    $('#enhanceTabs a').on('shown.bs.tab', function(e) {
        var tab = $(this).data('tab');
        loadTab(tab);
    });

    loadTab('<?php echo $activeTab; ?>');
});
</script>
    <?php
}
