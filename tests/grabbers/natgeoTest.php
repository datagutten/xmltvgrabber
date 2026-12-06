<?php

namespace datagutten\xmltv\tests\grabbers;

use datagutten\xmltv\grabbers;

class NatGeoNoSlug extends grabbers\base\natgeo
{
    public static string $xmltv_id = 'test.natgeo.no';
    public static string $language = 'nb';
    public static string $time_zone_str = 'Europe/Oslo';
}

class NatGeoInvalidSlug extends grabbers\base\natgeo
{
    public static string $xmltv_id = 'test.natgeo.no';
    public static string $slug = 'foo';
    public static string $language = 'nb';
    public static string $time_zone_str = 'Europe/Oslo';
}

class NatGeoInvalidLanguage extends grabbers\base\natgeo
{
    public static string $xmltv_id = 'test.natgeo.no';
    public static string $slug = 'foo';
    public static string $language = 'bad';
    public static string $time_zone_str = 'Europe/Oslo';
}

class natgeoTest extends grabberTestCase
{
    public function testNoSlug()
    {
        $grabber = new NatGeoNoSlug();
        $this->expectException(grabbers\exceptions\GrabberException::class);
        $this->expectExceptionMessageIs('Channel slug not defined in grabber datagutten\xmltv\tests\grabbers\NatGeoNoSlug');
        $grabber->grab();
    }

    public function testInvalidSlug()
    {
        $grabber = new NatGeoInvalidSlug();
        $this->expectException(grabbers\exceptions\GrabberException::class);
        $this->expectExceptionMessageIs('404 Not Found');
        $grabber->grab();
    }

    public function testInvalidLanguage()
    {
        $grabber = new NatGeoInvalidLanguage();
        $this->expectException(grabbers\exceptions\GrabberException::class);
        $this->expectExceptionMessageIs('Invalid language "bad" in grabber datagutten\xmltv\tests\grabbers\NatGeoInvalidLanguage');
        $grabber->grab();
    }
}
