<?php


namespace datagutten\xmltv\grabbers;


class disney_channel extends base\disney_no
{
    public static string $xmltv_id = 'disneychannel.no';
    public static string $url = 'https://tv.disney.no/api/tv-schedule?endpoint=https%3A%2F%2Fmatterhornjson.migration.dmed.technology%2Fdc-no.json';
}