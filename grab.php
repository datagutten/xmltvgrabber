<?php

use datagutten\xmltv\grabbers;

require __DIR__.'/vendor/autoload.php';
set_include_path(__DIR__);

if(isset($argv[1]) && $argv[1]!='all')
    $grabbers = [grabbers\grabbers::grabber($argv[1])];
else
    $grabbers = grabbers\grabbers::getGrabbers();

foreach ($grabbers as $grabber_class) {

    if (!isset($argv[2]))
        $start_timestamp = strtotime('midnight');
    else
        $start_timestamp = strtotime($argv[2]);

    if (!isset($argv[3])) //If no end timestamp is specified, end today
        $end_timestamp = $start_timestamp;
    else
        $end_timestamp = strtotime($argv[3]);

    printf("Grabbing %s from %s to %s\n", $grabber_class, date('c', $start_timestamp), date('c', $end_timestamp));

    for ($timestamp = $start_timestamp; $timestamp <= $end_timestamp; $timestamp = $timestamp + 86400) {
        /**
         * @var $grabber grabbers\base\common
         */
        try
        {
            $grabber = new $grabber_class;
            $file = $grabber->grab($timestamp);
        }
        catch (grabbers\exceptions\ConnectionError $e)
        {
            if ($e->getPrevious()::class == WpOrg\Requests\Exception\Http\Status429::class)
            {
                unset($grabbers[$grabber_class::$xmltv_id]);
                printf("Too many requests, removed grabber %s\n", $grabber_class::$xmltv_id);
            }
            else
                echo $e->getMessage() . "\n";
            continue;
        }
        catch (grabbers\exceptions\GrabberException|DateException $e)
        {
            echo $e->getMessage()."\n";
            continue;
        }
        if(empty($file))
            echo "No file found\n";
        else
            echo $file . "\n";
        unset($grabber);
    }
}