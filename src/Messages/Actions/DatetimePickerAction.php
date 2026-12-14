<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Messages\Actions;

use Arga\LaravelLine\Concerns\ChecksMessageValues;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * When tapped, the user picks a date, a time or both. LINE sends a postback event with $data, and the
 * picked value in LinePostbackEvent::$params ("date", "time" or "datetime").
 *
 * LINE has no time zones here: give $initial, $min and $max in the time zone you mean.
 *
 * @see https://developers.line.biz/en/reference/messaging-api/#datetime-picker-action
 */
final readonly class DatetimePickerAction implements Action
{
    use ChecksMessageValues;

    public const string DATE = 'date';

    public const string TIME = 'time';

    public const string DATETIME = 'datetime';

    /** The PHP date format and the pattern LINE accepts, per mode. */
    private const array FORMATS = [
        self::DATE => ['Y-m-d', '/^\d{4}-\d{2}-\d{2}$/', '2017-12-25'],
        self::TIME => ['H:i', '/^\d{2}:\d{2}$/', '06:15'],
        self::DATETIME => ['Y-m-d\TH:i', '/^\d{4}-\d{2}-\d{2}[Tt]\d{2}:\d{2}$/', '2017-12-25T06:15'],
    ];

    /**
     * @param  string  $label  The button label. In a quick reply it is 1 to 20 characters.
     * @param  string  $data  The data your webhook gets, at most 300 characters.
     * @param  string  $mode  "date", "time" or "datetime".
     * @param  string|null  $initial  The value the picker starts at, in the mode's format.
     * @param  string|null  $min  The earliest value the user can pick, in the mode's format.
     * @param  string|null  $max  The latest value the user can pick, in the mode's format.
     */
    public function __construct(
        public string $label,
        public string $data,
        public string $mode = self::DATETIME,
        public ?string $initial = null,
        public ?string $min = null,
        public ?string $max = null,
    ) {
        self::requireValue($label, 'The label of a datetime picker action');
        self::requireValue($data, 'The data of a datetime picker action');

        if (! array_key_exists($mode, self::FORMATS)) {
            throw new InvalidArgumentException(sprintf(
                'The mode of a datetime picker action must be "date", "time" or "datetime"; got [%s].',
                $mode,
            ));
        }

        foreach (['initial' => $initial, 'min' => $min, 'max' => $max] as $name => $value) {
            if ($value !== null && preg_match(self::FORMATS[$mode][1], $value) !== 1) {
                throw new InvalidArgumentException(sprintf(
                    'The %s value of a "%s" datetime picker must look like %s; got [%s].',
                    $name,
                    $mode,
                    self::FORMATS[$mode][2],
                    $value,
                ));
            }
        }
    }

    public static function make(string $label, string $data, string $mode = self::DATETIME): self
    {
        return new self($label, $data, $mode);
    }

    /**
     * The value the picker starts at. A DateTimeInterface is formatted for the mode. Returns a new action.
     */
    public function initial(DateTimeInterface|string|null $initial): self
    {
        return new self($this->label, $this->data, $this->mode, $this->format($initial), $this->min, $this->max);
    }

    /**
     * The earliest value the user can pick. A DateTimeInterface is formatted for the mode. Returns a new action.
     */
    public function min(DateTimeInterface|string|null $min): self
    {
        return new self($this->label, $this->data, $this->mode, $this->initial, $this->format($min), $this->max);
    }

    /**
     * The latest value the user can pick. A DateTimeInterface is formatted for the mode. Returns a new action.
     */
    public function max(DateTimeInterface|string|null $max): self
    {
        return new self($this->label, $this->data, $this->mode, $this->initial, $this->min, $this->format($max));
    }

    /**
     * @return array{type: 'datetimepicker', label: string, data: string, mode: string, initial?: string, min?: string, max?: string}
     */
    public function toArray(): array
    {
        $action = ['type' => 'datetimepicker', 'label' => $this->label, 'data' => $this->data, 'mode' => $this->mode];

        if ($this->initial !== null) {
            $action['initial'] = $this->initial;
        }

        if ($this->min !== null) {
            $action['min'] = $this->min;
        }

        if ($this->max !== null) {
            $action['max'] = $this->max;
        }

        return $action;
    }

    private function format(DateTimeInterface|string|null $value): ?string
    {
        return $value instanceof DateTimeInterface ? $value->format(self::FORMATS[$this->mode][0]) : $value;
    }
}
