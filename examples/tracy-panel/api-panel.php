<?php

declare(strict_types=1);

// Prints the HTML of the API panel from the JavaScript Tracy serves for an AJAX request, read from standard input.
preg_match('~Tracy\.Debug\.loadAjax\((\{.*\})\);~sU', (string) stream_get_contents(STDIN), $call);
$panels = json_decode($call[1] ?? '', true)['panels'] ?? '';
if (!preg_match('~id="tracy-debug-panel-Tomaj-NetteApi-Tracy-ApiPanel-ajax[^"]*" data-tracy-content=\'(.*?)\'></div>~s', $panels, $panel)) {
    fwrite(STDERR, "fail: the Tracy bar has no API panel\n");
    exit(1);
}
echo html_entity_decode($panel[1], ENT_QUOTES | ENT_HTML5);
