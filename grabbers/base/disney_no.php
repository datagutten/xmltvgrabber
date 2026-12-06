<?php


namespace datagutten\xmltv\grabbers\base;

use datagutten\xmltv\grabbers\exceptions;
use datagutten\xmltv\tools\build\programme;
use DateException;
use DateTimeImmutable;

/**
 * Common grabber class for Disney
 */
abstract class disney_no extends common
{
    public static string $language = 'nb';
    public static string $folder_suffix = 'disneychannel';
    public static string $url;
    public static string $time_zone_str = 'Europe/Oslo';

    function grab(?int $timestamp = null): ?string
    {
        list($day_start, $day_end) = $this->day_arg($timestamp);
        $this->tv->source(static::$url);
        $data = $this->download_cache(static::$url, $day_start, 'json');

        $schedule = json_decode($data, true);
        foreach ($schedule as $schedule_item)
        {
            try
            {
                $program_start = new DateTimeImmutable($schedule_item['TX_DATE'] . ' ' . $schedule_item['TX_TIME'], $this->time_zone);

                if ($program_start < $day_start)
                    continue;
                if ($program_start > $day_end)
                    break;

                if (isset($programme)) //The stop time of the previous program is the start of the current
                    $programme->stop($program_start);

                $programme = new programme($program_start, $this->tv);
                $programme->title($schedule_item['show_title']);
                if (!empty($schedule_item['episode_title']))
                    $programme->sub_title($schedule_item['episode_title']);
                $programme->description($schedule_item['description']);
            } catch (DateException $e)
            {

            }
        }
        if (!empty($programme))
            return $this->save_file($day_start);
        else
        {
            $cache_file = $this->local_file($day_start, 'json');
            unlink($cache_file);
            throw new exceptions\GrabberException(sprintf('No programs found for date %s', $day_start->format('Y-m-d')));
        }
    }
}
