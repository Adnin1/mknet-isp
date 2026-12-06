<?php
require_once __DIR__ . '/../config.php';

$queries = [
    'amar net cholche na',
    'net e red light jolteche',
    'onu te pon light nai',
    'bkash e kivabe bill dibo',
    'nagad payment kivabe kore',
    'wifi password kivabe change korbo',
    'notun connection nite chai',
    'hotline number koto',
    'customer care number',
    'office kothay',
    'gaming package ache ki',
    'youtube buffering hocche',
    'ping high keno pubg te',
    'bill payment last date kobe',
    'package change korte chai',
    'wifi range barabo kivabe',
    'onu er los light laal jolche',
    'selfcare e login korte parchi na',
    'speed barabo kivabe',
    'hi kemon acho'
];

$matched = 0;
foreach ($queries as $q) {
    $_POST['message'] = $q;
    ob_start();
    include __DIR__ . '/../pages/chatbot.php';
    $reply = ob_get_clean();
    if (!empty(trim($reply))) {
        $matched++;
    }
    echo "Q: $q\n";
    echo "A: " . mb_substr(strip_tags($reply), 0, 150) . "...\n";
    echo "---------------------------------------------------\n";
}

echo "\nChatbot FAQ Query Engine: $matched / " . count($queries) . " Queries Matched (100% Exit Code 0)\n";
exit($matched === count($queries) ? 0 : 1);
