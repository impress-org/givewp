<?php

namespace Give\Log;

use Exception;
use Give\Log\Helpers\Environment;
use Give\Log\ValueObjects\LogType;
use Throwable;

/**
 * Class Log
 *
 * The static facade intended to be the primary way of logging within GiveWP to make life easier.
 *
 * @since 2.21.0 Use array_diff_key to filter context data to prevent php warning with multi-dimension array
 * @since 2.20.0 add sensitive information redaction; store context as arrays for JSON serialization
 * @since 2.19.6 added debug
 * @since 2.10.0
 *
 * @note There are two special keywords used in the context that are representing category and source.
 * The default value for the Category is "Core" and for the source is "Give Core"
 * If you want to change the category and/or source, you should provide them as context attributes.
 * Source and category attributes should be written lowercase.
 *
 * @example
 *
 * Log::error( 'Error message', [
 *     'category' => 'Payment',
 *     'source' => 'Stripe add-on'
 * ] );
 *
 * @note Use as many contexts attributes as you need. The more the better.
 *
 * @example
 *
 *  Log::error( 'Error message', [
 *     'category' => 'Payment',
 *     'source' => 'Stripe add-on',
 *     'donation_id' => $donationId,
 *     'donor_id' => $donorId
 * ] );
 *
 * @note You can use an array or object as a context attribute value.
 *
 * @example
 *
 * try {
 *     something();
 * } catch ( Exception $exception ) {
 *   Log::error( 'Something went wrong', [
 *      'exception' => $exception,
 *      'additional_info' => [
 *          'donation_id' => $donationId
 *       ]
 *   ] );
 * }
 *
 *
 * @method static void error(string $message, array $context = [])
 * @method static void warning(string $message, array $context = [])
 * @method static void notice(string $message, array $context = [])
 * @method static void success(string $message, array $context = [])
 * @method static void info(string $message, array $context = [])
 * @method static void http(string $message, array $context = [])
 * @method static void spam(string $message, array $context = [])
 * @method static void debug(string $message, array $context = [])
 */
class Log
{
    /**
     * Context nested deeper than this is replaced with a marker.
     *
     * @since 4.21.0
     */
    private const MAX_DEPTH = 10;

    public function __call($name, $arguments)
    {
        list ($message, $context) = array_pad($arguments, 2, null);

        if (is_array($context)) {
            $context = $this->serializeAndRedactContext($context);

            // Default fields
            $data = array_filter(
                $context,
                function ($key) {
                    return array_key_exists($key, LogFactory::getDefaults());
                },
                ARRAY_FILTER_USE_KEY
            );

            // Additional context
            $data['context'] = array_diff_key(
                $context,
                $data
            );
        }

        // Set message
        if (!is_null($message)) {
            $data['message'] = $message;
        }

        // Set type
        $data['type'] = $name;

        try {
            $log = LogFactory::makeFromArray($data);
            $log->save();

            return $log;
        } catch (Exception $exception) {
            // The logger itself failed, so the PHP error log is the only place left to report it.
            error_log($exception->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- fallback when the GiveWP logger cannot save.
        }
    }

    /**
     * Takes the context array, serializes it, and redacts sensitive data.
     *
     * @since 4.21.0 Stop at object cycles and at MAX_DEPTH, and log a Throwable by its details instead of casting it.
     * @since 2.20.0
     *
     * @param array<int, true> $path IDs of the objects that contain this context, used to stop at a cycle.
     * @param array<int, true> $seen IDs of every object already written for this log entry.
     */
    private function serializeAndRedactContext(array $context, array $path = [], int $depth = 0, array &$seen = []): array
    {
        $redactedData = [];

        foreach ($context as $key => $value) {
            foreach (self::getRedactionList() as $redaction) {
                if (stripos($key, $redaction) !== false) {
                    $redactedData[$key] = '[[redacted]]';
                    continue 2;
                }
            }

            if (is_array($value) || is_object($value)) {
                $value = $this->serializeValue($value, $path, $depth + 1, $seen);
            }

            $redactedData[$key] = $value;
        }

        return $redactedData;
    }

    /**
     * Serializes an array or object from the context, replacing a cycle, an object already written for this entry, or
     * anything past MAX_DEPTH with a marker. Writing each object once keeps a large shared object graph from growing
     * the entry past what memory allows.
     *
     * @since 4.21.0
     *
     * @param array|object     $value
     * @param array<int, true> $path
     * @param array<int, true> $seen
     *
     * @return array|string
     */
    private function serializeValue($value, array $path, int $depth, array &$seen)
    {
        $type = is_object($value) ? get_class($value) : 'array';

        if ($depth > self::MAX_DEPTH) {
            return "[[max depth: $type]]";
        }

        if (is_array($value)) {
            return $this->serializeAndRedactContext($value, $path, $depth, $seen);
        }

        $id = spl_object_id($value);

        if (isset($path[$id])) {
            return "[[recursion: $type]]";
        }

        if (isset($seen[$id])) {
            return "[[repeated: $type]]";
        }

        $path[$id] = true;
        $seen[$id] = true;

        /*
         * Casting a Throwable would pull in its whole trace, call arguments included, so log its details and a trace without arguments instead.
         */
        $data = $value instanceof Throwable
            ? [
                'Message' => $value->getMessage(),
                'Code' => $value->getCode(),
                'File' => $value->getFile(),
                'Line' => $value->getLine(),
                'Trace' => $this->traceWithoutArguments($value),
            ]
            : (array)$value;

        return $this->serializeAndRedactContext(array_merge(['Object Class' => $type], $data), $path, $depth, $seen);
    }

    /**
     * Writes the trace one frame per line like getTraceAsString(), without call arguments, which can hold donor
     * details that key-based redaction can't see.
     *
     * @since 4.21.0
     */
    private function traceWithoutArguments(Throwable $throwable): string
    {
        $lines = [];

        foreach ($throwable->getTrace() as $index => $frame) {
            $location = isset($frame['file']) ? "{$frame['file']}({$frame['line']})" : '[internal function]';
            $function = ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? '');

            $lines[] = "#$index $location: $function()";
        }

        $lines[] = '#' . count($lines) . ' {main}';

        return implode("\n", $lines);
    }

    /**
     * Static helper for calling the logger methods
     *
     * @since 2.19.6 added conditional for logging debug()
     * @since 2.18.0 - always log errors, warnings & only log all if WP_DEBUG_LOG is enabled
     * @since 2.11.1
     *
     * @param array $arguments
     *
     * @param string $name
     */
    public static function __callStatic($name, $arguments)
    {
        /** @var Log $logger */
        $logger = give(__CLASS__);

        if ($name !== LogType::DEBUG && (in_array($name, ['error', 'warning']) || Environment::isWPDebugLogEnabled())) {
            call_user_func_array([$logger, $name], $arguments);
        }

        if (Environment::isGiveDebugEnabled()) {
            call_user_func_array([$logger, $name], $arguments);
        }
    }

    /**
     * @since 2.20.0
     *
     * Retrieves the redaction list after applying filters.
     */
    public static function getRedactionList(): array
    {
        static $list = null;

        if ($list === null) {
            $list = apply_filters('give_log_redaction_list', ['card', 'password', 'secret', 'token']);
        }

        return $list;
    }
}
