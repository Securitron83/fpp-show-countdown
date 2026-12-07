<?php
// fpp-show-countdown API endpoints (served under /api/plugin/fpp-show-countdown/...)

function getEndpointsfppshowcountdown()
{
    return array(
        array('method' => 'GET', 'endpoint' => 'status', 'callback' => 'fppShowCountdownStatus'),
        array('method' => 'GET', 'endpoint' => 'models', 'callback' => 'fppShowCountdownModels'),
        array('method' => 'GET', 'endpoint' => 'fonts', 'callback' => 'fppShowCountdownFonts'),
        array('method' => 'POST', 'endpoint' => 'test', 'callback' => 'fppShowCountdownTest'),
    );
}

function fppShowCountdownDataDir()
{
    global $settings;
    return $settings['mediaDirectory'] . '/plugindata/fpp-show-countdown';
}

// The overlay host the settings page asked about ('' = this FPP). Only a bare
// hostname / IP (optionally :port) is accepted.
function fppShowCountdownBase()
{
    $host = isset($_GET['host']) ? trim($_GET['host']) : '';
    if ($host === '' || $host === 'localhost' || $host === '127.0.0.1' ||
        !preg_match('/^[A-Za-z0-9.\-]+(:[0-9]{1,5})?$/', $host)) {
        return 'http://127.0.0.1/api';
    }
    return 'http://' . $host . '/api';
}

function fppShowCountdownFetch($url)
{
    $ctx = stream_context_create(array('http' => array('timeout' => 3, 'ignore_errors' => true)));
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        return null;
    }
    return json_decode($raw, true);
}

// GET /api/plugin/fpp-show-countdown/status -- what the daemon is showing now
function fppShowCountdownStatus()
{
    $f = fppShowCountdownDataDir() . '/status.json';
    $result = array('state' => 'stopped', 'text' => null, 'reason' => 'daemon not running');
    if (is_file($f)) {
        $s = json_decode(@file_get_contents($f), true);
        if (is_array($s)) {
            $result = $s;
            if (isset($s['updated']) && time() - intval($s['updated']) > 15) {
                $result['state'] = 'stopped';
                $result['reason'] = 'daemon not running';
            }
        }
    }
    return json($result);
}

// GET /api/plugin/fpp-show-countdown/models?host=<ip> -- pixel overlay models
function fppShowCountdownModels()
{
    $models = fppShowCountdownFetch(fppShowCountdownBase() . '/overlays/models');
    $out = array();
    if (is_array($models)) {
        foreach ($models as $m) {
            if (isset($m['Name'])) {
                $out[] = array(
                    'name' => $m['Name'],
                    'width' => isset($m['width']) ? $m['width'] : null,
                    'height' => isset($m['height']) ? $m['height'] : null,
                );
            }
        }
    }
    return json(array('ok' => is_array($models), 'models' => $out));
}

// GET /api/plugin/fpp-show-countdown/fonts?host=<ip> -- fonts the overlay can use
function fppShowCountdownFonts()
{
    $fonts = fppShowCountdownFetch(fppShowCountdownBase() . '/overlays/fonts');
    return json(array('ok' => is_array($fonts), 'fonts' => is_array($fonts) ? array_values($fonts) : array()));
}

// POST /api/plugin/fpp-show-countdown/test  {"text": "...", "seconds": 10}
// Shows a test message (still never over a playing sequence).
function fppShowCountdownTest()
{
    $req = json_decode(file_get_contents('php://input'), true);
    $text = (is_array($req) && isset($req['text'])) ? substr(strval($req['text']), 0, 200) : 'Test';
    $secs = (is_array($req) && isset($req['seconds'])) ? max(1, min(60, intval($req['seconds']))) : 10;
    $dir = fppShowCountdownDataDir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $ok = @file_put_contents($dir . '/test.json', json_encode(array(
        'text' => str_replace('|', "\n", $text),
        'until' => time() + $secs,
    ))) !== false;
    return json(array('ok' => $ok));
}
