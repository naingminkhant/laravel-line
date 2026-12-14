<?php

declare(strict_types=1);

use Arga\LaravelLine\Messages\Actions\Action;
use Arga\LaravelLine\Messages\Actions\DatetimePickerAction;
use Arga\LaravelLine\Messages\Actions\MessageAction;
use Arga\LaravelLine\Messages\Actions\PostbackAction;
use Arga\LaravelLine\Messages\Actions\UriAction;

describe('MessageAction', function () {
    it('is an Action', function () {
        expect(MessageAction::make('Yes'))->toBeInstanceOf(Action::class);
    });

    it('uses the label as the text by default', function () {
        expect(MessageAction::make('Yes')->toArray())->toBe(['type' => 'message', 'label' => 'Yes', 'text' => 'Yes']);
    });

    it('uses its own text when given', function () {
        expect(MessageAction::make('Yes', 'I agree')->toArray())
            ->toBe(['type' => 'message', 'label' => 'Yes', 'text' => 'I agree']);
    });

    it('rejects an empty label or text', function (string $label, ?string $text) {
        MessageAction::make($label, $text);
    })->throws(InvalidArgumentException::class)->with([
        'empty label' => ['', null],
        'blank label' => [' ', 'x'],
        'empty text' => ['Yes', ''],
        'blank text' => ['Yes', '  '],
    ]);
});

describe('UriAction', function () {
    it('is an Action', function () {
        expect(UriAction::make('Open', 'https://example.com'))->toBeInstanceOf(Action::class);
    });

    it('turns into a LINE uri action', function () {
        expect(UriAction::make('Open', 'https://example.com')->toArray())
            ->toBe(['type' => 'uri', 'label' => 'Open', 'uri' => 'https://example.com']);
    });

    it('accepts http, https, line and tel in any case', function (string $uri) {
        expect(UriAction::make('Go', $uri)->uri)->toBe($uri);
    })->with([
        'http' => ['http://example.com'],
        'https' => ['https://example.com'],
        'line' => ['line://nv/location'],
        'tel' => ['tel:0123456789'],
        'upper' => ['HTTPS://example.com'],
        'mixed' => ['Tel:123'],
    ]);

    it('rejects another scheme or a missing one', function (string $uri) {
        UriAction::make('Go', $uri);
    })->throws(InvalidArgumentException::class, 'must start with')->with([
        'ftp' => ['ftp://example.com'],
        'javascript' => ['javascript:alert(1)'],
        'none' => ['example.com'],
        'empty' => [''],
        'leading space' => [' https://example.com'],
    ]);

    it('rejects an empty label', function () {
        UriAction::make('', 'https://example.com');
    })->throws(InvalidArgumentException::class);
});

describe('PostbackAction', function () {
    it('is an Action', function () {
        expect(PostbackAction::make('Buy', 'a=1'))->toBeInstanceOf(Action::class);
    });

    it('turns into a LINE postback action', function () {
        expect(PostbackAction::make('Buy', 'a=1')->toArray())
            ->toBe(['type' => 'postback', 'label' => 'Buy', 'data' => 'a=1']);
    });

    it('adds the display text and returns a new action', function () {
        $original = PostbackAction::make('Buy', 'a=1');
        $with = $original->displayText('Bought');

        expect($with)->not->toBe($original)
            ->and($original->displayText)->toBeNull()
            ->and($original->toArray())->not->toHaveKey('displayText')
            ->and($with->toArray())->toBe(['type' => 'postback', 'label' => 'Buy', 'data' => 'a=1', 'displayText' => 'Bought']);
    });

    it('leaves out a null or empty display text', function (?string $text) {
        expect(PostbackAction::make('Buy', 'a=1')->displayText($text)->toArray())->not->toHaveKey('displayText');
    })->with([null, '']);

    it('rejects an empty label or data', function (string $label, string $data) {
        PostbackAction::make($label, $data);
    })->throws(InvalidArgumentException::class)->with([
        'empty label' => ['', 'a=1'],
        'blank label' => [' ', 'a=1'],
        'empty data' => ['Buy', ''],
        'blank data' => ['Buy', ' '],
    ]);
});

describe('DatetimePickerAction', function () {
    it('is an Action and defaults to datetime mode', function () {
        $action = DatetimePickerAction::make('Pick', 'a=1');

        expect($action)->toBeInstanceOf(Action::class)
            ->and($action->toArray())->toBe(['type' => 'datetimepicker', 'label' => 'Pick', 'data' => 'a=1', 'mode' => 'datetime']);
    });

    it('exposes the mode constants', function () {
        expect(DatetimePickerAction::DATE)->toBe('date')
            ->and(DatetimePickerAction::TIME)->toBe('time')
            ->and(DatetimePickerAction::DATETIME)->toBe('datetime');
    });

    it('takes strings in the format of each mode', function (string $mode, string $initial, string $min, string $max) {
        $action = DatetimePickerAction::make('Pick', 'a=1', $mode)->initial($initial)->min($min)->max($max);

        expect($action->toArray())->toBe([
            'type' => 'datetimepicker', 'label' => 'Pick', 'data' => 'a=1', 'mode' => $mode,
            'initial' => $initial, 'min' => $min, 'max' => $max,
        ]);
    })->with([
        'date' => ['date', '2017-12-25', '2017-01-01', '2017-12-31'],
        'time' => ['time', '06:15', '00:00', '23:59'],
        'datetime' => ['datetime', '2017-12-25T06:15', '2017-01-01T00:00', '2017-12-31T23:59'],
        'lowercase t' => ['datetime', '2017-12-25t06:15', '2017-01-01t00:00', '2017-12-31t23:59'],
    ]);

    it('formats a DateTimeInterface per mode', function (string $mode, string $expected) {
        $date = new DateTimeImmutable('2017-12-25 06:15:42');
        $action = DatetimePickerAction::make('Pick', 'a=1', $mode)->initial($date)->min($date)->max(DateTime::createFromImmutable($date));

        expect($action->initial)->toBe($expected)
            ->and($action->min)->toBe($expected)
            ->and($action->max)->toBe($expected);
    })->with([
        'date' => ['date', '2017-12-25'],
        'time' => ['time', '06:15'],
        'datetime' => ['datetime', '2017-12-25T06:15'],
    ]);

    it('returns new actions from the withers and leaves the original alone', function () {
        $original = DatetimePickerAction::make('Pick', 'a=1', 'date');
        $with = $original->initial('2017-12-25');

        expect($with)->not->toBe($original)
            ->and($original->initial)->toBeNull()
            ->and($original->toArray())->not->toHaveKeys(['initial', 'min', 'max'])
            ->and($with->min('2017-01-01')->initial)->toBe('2017-12-25');
    });

    it('clears a value with null', function () {
        $action = DatetimePickerAction::make('Pick', 'a=1', 'date')->initial('2017-12-25')->initial(null);

        expect($action->toArray())->not->toHaveKey('initial');
    });

    it('rejects a bad mode', function () {
        DatetimePickerAction::make('Pick', 'a=1', 'week');
    })->throws(InvalidArgumentException::class, 'must be "date", "time" or "datetime"');

    it('rejects a string in the wrong format for the mode', function (string $mode, string $value) {
        DatetimePickerAction::make('Pick', 'a=1', $mode)->initial($value);
    })->throws(InvalidArgumentException::class, 'must look like')->with([
        'date with time' => ['date', '2017-12-25T06:15'],
        'date short' => ['date', '2017-12-5'],
        'time with seconds' => ['time', '06:15:00'],
        'time with date' => ['time', '2017-12-25'],
        'datetime with space' => ['datetime', '2017-12-25 06:15'],
        'datetime date only' => ['datetime', '2017-12-25'],
        'empty' => ['date', ''],
    ]);

    it('checks min and max like initial', function () {
        DatetimePickerAction::make('Pick', 'a=1', 'date')->max('nope');
    })->throws(InvalidArgumentException::class, 'The max value');

    it('rejects an empty label or data', function (string $label, string $data) {
        DatetimePickerAction::make($label, $data);
    })->throws(InvalidArgumentException::class)->with([
        'empty label' => ['', 'a=1'],
        'empty data' => ['Pick', ''],
        'blank data' => ['Pick', ' '],
    ]);
});
