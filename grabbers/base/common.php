<?Php

namespace datagutten\xmltv\grabbers\base;

use datagutten\xmltv\grabbers\exceptions;
use datagutten\xmltv\tools\build\tv;
use datagutten\xmltv\tools\common\files;
use datagutten\xmltv\tools\data\BaseElement;
use datagutten\xmltv\tools\exceptions\ChannelNotFoundException;
use DateException;
use DateInvalidTimeZoneException;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use FileNotFoundException;
use WpOrg\Requests;

/**
 * Base class for all grabbers
 */
abstract class common
{
    /**
     * @var files Files class
     */
    public files $files;
    /**
     * @var tv tv class
     */
    public tv $tv;
    /**
     * @var Requests\Session Requests session
     */
    protected Requests\Session $session;

    /**
     * @var bool Check if there is a newer version of cached data available
     */
    public static bool $refetch = false;

    /**
     * @var string Channel language code according to RFC 1766
     * @link https://en.wikipedia.org/wiki/IETF_language_tag
     */
    public static string $language;
    /**
     * @var string XMLTV DNS-like channel id
     */
    public static string $xmltv_id;

    /**
     * @var string
     */
    public static string $sub_folder;

    /**
     * @var string Suffix added to sub folder and raw data folder
     */
    public static string $folder_suffix;

    /**
     * @var string Time zone string
     */
    public static string $time_zone_str;

    /**
     * @var DateTimeZone Time zone objet
     */
    public DateTimeZone $time_zone;

    /**
     * common constructor.
     * @throws FileNotFoundException|DateInvalidTimeZoneException
     */
    public function __construct()
    {
        $config = require 'config.php';

        if (empty(static::$folder_suffix))
            $folder = $config['xmltv_sub_folder'];
        else
            $folder = $config['xmltv_sub_folder'] . '_' . static::$folder_suffix;

        if (!file_exists($config['xmltv_path']))
            mkdir($config['xmltv_path'], 0777, true);

        $this->files = new files($config['xmltv_path'], [$folder]);
        $this->tv = new tv($channel ?? static::$xmltv_id, $language ?? static::$language);
        $this->session = new Requests\Session();
        if (!empty(static::$time_zone_str))
            $this->time_zone = new DateTimeZone(static::$time_zone_str);
    }

    /**
     * HTTP GET request
     * @param string $url URL to GET
     * @param array $headers Headers to pass to Requests::get
     * @param array $options Options to pass to Requests::get
     * @return string Response body
     * @throws exceptions\ConnectionError
     */
    protected function get(string $url, array $headers = [], array $options = [])
    {
        try
        {
            $response = $this->session->get($url, $headers, $options);
            $response->throw_for_status();
        }
        catch (Requests\Exception $e)
        {
            throw new exceptions\ConnectionError($e->getMessage(), $e->getCode(), $e);
        }

        return $response->body;
    }

    /**
     * Download and save the original data
     * @param string $url URL
     * @param int|DateTimeInterface|null $timestamp Timestamp for the saved file
     * @param string $extension Extension for saved file
     * @param int $timeout HTTP requests timeout in seconds
     * @param array $headers HTTP headers to add to the request
     * @return string
     * @throws exceptions\ConnectionError
     * @throws exceptions\XMLTVError
     */
    public function download(string $url, int|DateTimeInterface|null $timestamp, string $extension = 'html', int $timeout = 10, array $headers = [])
    {
        try
        {
            $body = $this->get($url, $headers, ['timeout' => 2]);
        }
        catch (exceptions\ConnectionError $e)
        {
            $body = $this->get($url, $headers, ['timeout' => $timeout]);
        }
        $file = $this->local_file($timestamp, $extension);
        file_put_contents($file, $body);
        return $body;
    }

    /**
     * Download and save the original data if not cached
     * @param string $url URL
     * @param int|DateTimeInterface|null $timestamp Timestamp for the saved file
     * @param string $extension Extension for saved file
     * @param int $timeout HTTP requests timeout in seconds
     * @param array $headers HTTP headers to add to the request
     * @return string
     * @throws exceptions\ConnectionError|exceptions\XMLTVError
     */
    public function download_cache(string $url, int|DateTimeInterface|null $timestamp = null, string $extension = 'html', int $timeout = 10, array $headers = [])
    {
        try
        {
            $data = $this->load_local_file($timestamp, $extension);
            if(static::$refetch)
            {
                $response = $this->session->head($url, $headers, ['timeout' => $timeout]);
                if ($response->status_code == 200)
                {
                    if(!empty($response->headers['content-length']))
                        $remote_size = $response->headers['content-length'];
                    else
                    {
                        $data = $this->get($url, $headers, ['timeout' => $timeout]);
                        $remote_size = strlen($data);
                    }
                    $file = $this->local_file($timestamp, $extension);
                    $local_size = filesize($file);
                    if ($local_size != $remote_size)
                    {
                        $bad_file = $this->local_file($timestamp, sprintf('%d.%s', $local_size, $extension));
                        rename($file, $bad_file); //Rename existing file before downloading a new file
                        return $this->download($url, $timestamp, $extension, $timeout, $headers);
                    }
                }
            }
            return $data;
        }
        catch (FileNotFoundException $e)
        {
            return $this->download($url, $timestamp, $extension, $timeout, $headers);
        }
    }

    /**
     * Get XMLTV file
     * Wrapper for datagutten\xmltv\tools\common\files with project specific exception
     * @param string $channel XMLTV channel id
     * @param int|DateTimeInterface|null $timestamp Timestamp for the date to get
     * @param ?string $sub_folder Sub folder of channel folder
     * @param string $extension File extension
     * @param bool $create Create folder
     * @return string File name
     * @throws exceptions\XMLTVError
     */
    protected function file(string $channel, int|DateTimeInterface|null $timestamp = null, ?string $sub_folder = null, string $extension = 'xml', bool $create = false)
    {
        try
        {
            return $this->files->file($channel, $timestamp, $sub_folder, $extension, $create);
        }
        catch (ChannelNotFoundException $e)
        {
            throw new exceptions\XMLTVError($e->getMessage(), 0, $e);
        }
    }

    /**
     * @param int|DateTimeInterface $timestamp Timestamp
     * @param string $extension File extension
     * @return string File name
     * @throws exceptions\XMLTVError
     */
    public function local_file(int|DateTimeInterface $timestamp, string $extension = 'html')
    {
        if (!empty(static::$folder_suffix))
            return $this->file(static::$xmltv_id, $timestamp, 'raw_data_' . static::$folder_suffix, $extension, true);
        else
            return $this->file(static::$xmltv_id, $timestamp, 'raw_data', $extension, true);
    }

    /**
     * @param int|DateTimeInterface $timestamp Timestamp
     * @param string $extension File extension
     * @return string
     * @throws FileNotFoundException|exceptions\XMLTVError
     */
    public function load_local_file(int|DateTimeInterface $timestamp, string $extension = 'html')
    {
        $file = $this->local_file($timestamp, $extension);
        if(file_exists($file))
            return file_get_contents($file);
        else
        {
            throw new FileNotFoundException($file);
        }
    }

    /**
     * Get start and end of day
     * @param int $timestamp
     * @return array
     * @deprecated Use day_arg
     */
    public static function day_start_end(int $timestamp): array
    {
        $day_start = strtotime('midnight', $timestamp);
        $day_end = strtotime('23:59', $timestamp);
        return [$day_start, $day_end];
    }

    /**
     * @param int|DateTimeImmutable|null $day
     * @return array{DateTimeImmutable, DateTimeImmutable}
     * @throws DateMalformedStringException Invalid date string
     */
    public function day_arg(int|DateTimeInterface|null $day = null): array
    {
        $day = BaseElement::parseTime($day ?? 'now', $this->time_zone);
        $day = $day->setTimezone($this->time_zone);
        $day_start = $day->setTime(0, 0);
        $day_end = $day->setTime(23, 59, 59, 59);
        return [$day_start, $day_end];
    }

    /**
     * Parse timestamp and convert to correct time zone
     * @param int $timestamp
     * @return DateTimeImmutable
     * @throws DateMalformedStringException
     */
    public function parse_timestamp_tz(int $timestamp): DateTimeImmutable
    {
        return new DateTimeImmutable(sprintf('@%d', $timestamp))->setTimezone($this->time_zone);
    }

    /**
     * @param int $timestamp Time stamp for the day to grab
     * @return ?string File name
     * @codeCoverageIgnore
     * @throws exceptions\GrabberException
     * @throws DateException
     */
    abstract public function grab(int $timestamp = 0): ?string;

    /**
     * Save XML file
     * @param int|DateTimeInterface $timestamp
     * @return ?string File name
     * @throws exceptions\XMLTVError
     * @throws exceptions\GrabberException No programs found
     */
    public function save_file(int|DateTimeInterface $timestamp): ?string
    {
        $file = $this->file(static::$xmltv_id, $timestamp, null, 'xml', true);
        $count = $this->tv->xml->{'programme'}->count();
        if ($count == 0)
            throw new exceptions\GrabberException(sprintf('No programs found for date %s', date('Y-m-d', $timestamp)));
        $xml_string = $this->tv->format_output();
        $this->files->filesystem->dumpFile($file, $xml_string);
        return $file;
    }
}
