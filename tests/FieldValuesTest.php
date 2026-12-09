<?php

declare(strict_types=1);

namespace E98\YouTrack\Tests;

use E98\YouTrack\Exceptions\NotFoundException;
use E98\YouTrack\Exceptions\YouTrackException;
use E98\YouTrack\Facades\YouTrack;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

final class FieldValuesTest extends TestCase
{
    /**
     * @return list<array<string, mixed>>
     */
    private function issueFields(): array
    {
        return [
            [
                'id' => '107-3',
                'name' => 'Priority',
                '$type' => 'SingleEnumIssueCustomField',
                'projectCustomField' => [
                    'field' => ['name' => 'Priority'],
                    'bundle' => ['id' => '94-1', '$type' => 'EnumBundle', 'values' => [
                        ['id' => '95-1', 'name' => 'Normal'],
                        ['id' => '95-2', 'name' => 'Critical'],
                    ]],
                ],
            ],
            [
                'id' => '107-45',
                'name' => 'Ügyfél státusz',
                '$type' => 'SingleEnumIssueCustomField',
                'projectCustomField' => [
                    'field' => ['name' => 'Ügyfél státusz'],
                    'bundle' => ['id' => '94-6', '$type' => 'EnumBundle', 'values' => [
                        ['id' => '95-33', 'name' => 'Befogadva'],
                        ['id' => '95-34', 'name' => 'Beküldött'],
                        ['id' => '95-36', 'name' => 'Tisztázandó'],
                    ]],
                ],
            ],
            [
                'id' => '107-9',
                'name' => 'Due date',
                '$type' => 'DateIssueCustomField',
                'projectCustomField' => ['field' => ['name' => 'Due date']],
            ],
        ];
    }

    public function test_field_values_returns_the_names_in_order(): void
    {
        Http::fake(['pm.test/api/issues/DEV-243/customFields*' => Http::response($this->issueFields())]);

        $values = YouTrack::issues()->fieldValues('DEV-243', 'Ügyfél státusz');

        $this->assertSame(['Befogadva', 'Beküldött', 'Tisztázandó'], $values);
        Http::assertSent(function (Request $r): bool {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return $r->method() === 'GET'
                && str_starts_with($r->url(), 'https://pm.test/api/issues/DEV-243/customFields?')
                && str_contains($q['fields'], 'bundle(id,$type,values(id,name))');
        });
    }

    public function test_the_field_name_is_matched_case_insensitively(): void
    {
        Http::fake(['pm.test/api/issues/DEV-243/customFields*' => Http::response($this->issueFields())]);

        $this->assertSame(['Normal', 'Critical'], YouTrack::issues()->fieldValues('DEV-243', 'priority'));
        $this->assertSame(['Befogadva', 'Beküldött', 'Tisztázandó'], YouTrack::issues()->fieldValues('DEV-243', 'ÜGYFÉL STÁTUSZ'));
    }

    public function test_a_field_without_a_value_list_is_an_error(): void
    {
        Http::fake(['pm.test/api/issues/DEV-243/customFields*' => Http::response($this->issueFields())]);

        $this->expectException(YouTrackException::class);
        $this->expectExceptionMessage("Field 'Due date' of DEV-243 has no list of predefined values.");

        YouTrack::issues()->fieldValues('DEV-243', 'Due date');
    }

    public function test_an_unknown_field_lists_the_available_ones(): void
    {
        Http::fake(['pm.test/api/issues/DEV-243/customFields*' => Http::response($this->issueFields())]);

        try {
            YouTrack::issues()->fieldValues('DEV-243', 'Nope');
            $this->fail('Expected YouTrackException.');
        } catch (YouTrackException $e) {
            $this->assertStringContainsString("has no field 'Nope'", $e->getMessage());
            $this->assertStringContainsString("'Priority', 'Ügyfél státusz', 'Due date'", $e->getMessage());
        }
    }

    public function test_a_missing_issue_throws_not_found(): void
    {
        Http::fake(['pm.test/api/issues/DEV-999/customFields*' => Http::response(['error' => 'Not Found'], 404)]);

        $this->expectException(NotFoundException::class);

        YouTrack::issues()->fieldValues('DEV-999', 'Priority');
    }

    public function test_the_fake_returns_registered_values_and_records_the_call(): void
    {
        $fake = YouTrack::fake()
            ->withIssue('DEV-1')
            ->withFieldValues('Ügyfél státusz', ['Beküldött', 'Tisztázandó']);

        $values = YouTrack::issues()->fieldValues('dev-1', 'ügyfél státusz');

        $this->assertSame(['Beküldött', 'Tisztázandó'], $values);
        $this->assertSame([['id' => 'DEV-1', 'field' => 'ügyfél státusz']], $fake->recorded('fieldValues'));
    }

    public function test_the_fake_rejects_an_unregistered_field_with_a_hint(): void
    {
        YouTrack::fake()->withIssue('DEV-1')->withFieldValues('Ügyfél státusz', ['Beküldött']);

        try {
            YouTrack::issues()->fieldValues('DEV-1', 'Priority');
            $this->fail('Expected YouTrackException.');
        } catch (YouTrackException $e) {
            $this->assertStringContainsString("withFieldValues()", $e->getMessage());
            $this->assertStringContainsString("'Ügyfél státusz'", $e->getMessage());
        }
    }

    public function test_the_fake_requires_an_existing_issue(): void
    {
        YouTrack::fake()->withFieldValues('Priority', ['Normal']);

        $this->expectException(NotFoundException::class);

        YouTrack::issues()->fieldValues('DEV-404', 'Priority');
    }
}
