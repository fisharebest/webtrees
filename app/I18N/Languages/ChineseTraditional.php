<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Fisharebest\Webtrees\I18N\Languages;

use Fisharebest\Encoding\UTF8;
use Fisharebest\Webtrees\Enums\Script;
use Fisharebest\Webtrees\Relationship;
use Fisharebest\Webtrees\Report\PaperSize;

final readonly class ChineseTraditional extends AbstractLanguage
{
    protected const string    ENDONYM            = '繁體中文';
    protected const PaperSize PAPER_SIZE         = PaperSize::A4;
    protected const string    LANGUAGE_TAG       = 'zh-Hant';
    protected const string    LOCALE_CODE        = 'zh_CN@collation=phonebook';
    protected const int       MINIMUM_GROUPING_DIGITS = 3;
    protected const Script    SCRIPT             = Script::Hant;
    protected const bool      SURNAME_FIRST      = true;
    protected const string    DATE_ABOUT         = '關于 %s';
    protected const string    DATE_AFTER         = '在 %s 之後';
    protected const string    DATE_BEFORE        = '在 %s 之前';
    protected const string    DATE_BETWEEN_AND   = '在 %s 和 %s 間';
    protected const string    DATE_CALCULATED    = '計算出 %s';
    protected const string    DATE_ESTIMATED     = '估計 %s';
    protected const string    DATE_FROM          = '從 %s';
    protected const string    DATE_FROM_TO       = '從 %s 到 %s';
    protected const string    DATE_INTERPRETED   = '解釋 %s';
    protected const string    DATE_TO            = '到 %s';
    protected const string    ERA_BCE            = '%s' . UTF8::NO_BREAK_SPACE . '紀元前';
    protected const string    ERA_CE             = 'AD' . UTF8::NO_BREAK_SPACE . '%s';
    protected const string    LIST_SEPARATOR     = '、';
    protected const string    LIST_SEPARATOR_AND = '和';
    protected const string    LIST_SEPARATOR_OR  = '或';

    protected const array GREGORIAN_MONTHS_NOMINATIVE = [
        '',
        '1',
        '2',
        '3',
        '4',
        '5',
        '6',
        '7',
        '8',
        '9',
        '10',
        '11',
        '12',
    ];

    protected const array GREGORIAN_MONTHS_GENITIVE = self::GREGORIAN_MONTHS_NOMINATIVE;

    protected const array GREGORIAN_MONTHS_LOCATIVE = self::GREGORIAN_MONTHS_NOMINATIVE;

    protected const array GREGORIAN_MONTHS_INSTRUMENTAL = self::GREGORIAN_MONTHS_NOMINATIVE;

    protected const array JEWISH_MONTHS_NOMINATIVE = [
        '',
        '1',
        '2',
        '3',
        '4',
        '5',
        '6',
        '7',
        '7',
        '8',
        '9',
        '10',
        '11',
        '12',
        '13',
    ];

    protected const array JEWISH_MONTHS_GENITIVE = self::JEWISH_MONTHS_NOMINATIVE;

    protected const array JEWISH_MONTHS_LOCATIVE = self::JEWISH_MONTHS_NOMINATIVE;

    protected const array JEWISH_MONTHS_INSTRUMENTAL = self::JEWISH_MONTHS_NOMINATIVE;

    protected const array FRENCH_MONTHS_NOMINATIVE = [
        '',
        '1',
        '2',
        '3',
        '4',
        '5',
        '6',
        '7',
        '8',
        '9',
        '10',
        '11',
        '12',
        '13',
    ];

    protected const array FRENCH_MONTHS_GENITIVE = self::FRENCH_MONTHS_NOMINATIVE;

    protected const array FRENCH_MONTHS_LOCATIVE = self::FRENCH_MONTHS_NOMINATIVE;

    protected const array FRENCH_MONTHS_INSTRUMENTAL = self::FRENCH_MONTHS_NOMINATIVE;

    protected const array HIJRI_MONTHS_NOMINATIVE = [
        '',
        '1',
        '2',
        '3',
        '4',
        '5',
        '6',
        '7',
        '8',
        '9',
        '10',
        '11',
        '12',
    ];

    protected const array HIJRI_MONTHS_GENITIVE = self::HIJRI_MONTHS_NOMINATIVE;

    protected const array HIJRI_MONTHS_LOCATIVE = self::HIJRI_MONTHS_NOMINATIVE;

    protected const array HIJRI_MONTHS_INSTRUMENTAL = self::HIJRI_MONTHS_NOMINATIVE;

    protected const array JALALI_MONTHS_NOMINATIVE = [
        '',
        '1',
        '2',
        '3',
        '4',
        '5',
        '6',
        '7',
        '8',
        '9',
        '10',
        '11',
        '12',
    ];

    protected const array JALALI_MONTHS_GENITIVE = self::JALALI_MONTHS_NOMINATIVE;

    protected const array JALALI_MONTHS_LOCATIVE = self::JALALI_MONTHS_NOMINATIVE;

    protected const array JALALI_MONTHS_INSTRUMENTAL = self::JALALI_MONTHS_NOMINATIVE;

    public function assembleDate(string $day, string $month, string $year): string
    {
        $parts = [];

        if ($year !== '') {
            $parts[] = $year . '年';
        }

        if ($month !== '') {
            $parts[] = $month . '月';
        }

        if ($day !== '') {
            $parts[] = $day . '日';
        }

        return implode(' ', $parts);
    }

    public function dateOrder(): string
    {
        return 'YMD';
    }

        /** @return array{string, string} */
    private function zh(string $s): array
    {
        return [$s, $s . '的%s'];
    }

    /**
     * @return array<Relationship>
     */
    public function relationships(): array
    {
        return [
            // Adopted
            Relationship::fixed(...$this->zh('養母'))->adoptive()->mother(),
            Relationship::fixed(...$this->zh('養父'))->adoptive()->father(),
            Relationship::fixed(...$this->zh('養父母'))->adoptive()->parent(),
            Relationship::fixed(...$this->zh('養女'))->adopted()->daughter(),
            Relationship::fixed(...$this->zh('養子'))->adopted()->son(),
            Relationship::fixed(...$this->zh('養子女'))->adopted()->child(),
            // Fostered
            Relationship::fixed(...$this->zh('寄養母親'))->fostering()->mother(),
            Relationship::fixed(...$this->zh('寄養父親'))->fostering()->father(),
            Relationship::fixed(...$this->zh('寄養父母'))->fostering()->parent(),
            Relationship::fixed(...$this->zh('寄養女'))->fostered()->daughter(),
            Relationship::fixed(...$this->zh('寄養子'))->fostered()->son(),
            Relationship::fixed(...$this->zh('寄養子女'))->fostered()->child(),
            // Step
            Relationship::fixed(...$this->zh('繼母'))->parent()->wife(),
            Relationship::fixed(...$this->zh('繼父'))->parent()->husband(),
            Relationship::fixed(...$this->zh('繼女'))->married()->spouse()->daughter(),
            Relationship::fixed(...$this->zh('繼子'))->married()->spouse()->son(),
            Relationship::fixed(...$this->zh('繼子女'))->married()->spouse()->child(),
            // Parents
            Relationship::fixed(...$this->zh('母親'))->mother(),
            Relationship::fixed(...$this->zh('父親'))->father(),
            Relationship::fixed(...$this->zh('父母'))->parent(),
            // Children
            Relationship::fixed(...$this->zh('女兒'))->daughter(),
            Relationship::fixed(...$this->zh('兒子'))->son(),
            Relationship::fixed(...$this->zh('孩子'))->child(),
            // Siblings — elder/younger distinction
            Relationship::fixed(...$this->zh('雙胞胎姐姐'))->multiple()->older()->sister(),
            Relationship::fixed(...$this->zh('雙胞胎妹妹'))->multiple()->younger()->sister(),
            Relationship::fixed(...$this->zh('雙胞胎哥哥'))->multiple()->older()->brother(),
            Relationship::fixed(...$this->zh('雙胞胎弟弟'))->multiple()->younger()->brother(),
            Relationship::fixed(...$this->zh('雙胞胎'))->multiple()->sibling(),
            Relationship::fixed(...$this->zh('姐姐'))->older()->sister(),
            Relationship::fixed(...$this->zh('哥哥'))->older()->brother(),
            Relationship::fixed(...$this->zh('妹妹'))->younger()->sister(),
            Relationship::fixed(...$this->zh('弟弟'))->younger()->brother(),
            Relationship::fixed(...$this->zh('姐妹'))->sister(),
            Relationship::fixed(...$this->zh('兄弟'))->brother(),
            Relationship::fixed(...$this->zh('兄弟姐妹'))->sibling(),
            // Half-siblings
            Relationship::fixed(...$this->zh('同父異母姐妹'))->father()->daughter(),
            Relationship::fixed(...$this->zh('同父異母兄弟'))->father()->son(),
            Relationship::fixed(...$this->zh('同母異父姐妹'))->mother()->daughter(),
            Relationship::fixed(...$this->zh('同母異父兄弟'))->mother()->son(),
            Relationship::fixed(...$this->zh('同父異母/同母異父兄弟姐妹'))->parent()->child(),
            // Partners
            Relationship::fixed(...$this->zh('前妻'))->divorced()->partner()->female(),
            Relationship::fixed(...$this->zh('前夫'))->divorced()->partner()->male(),
            Relationship::fixed(...$this->zh('前配偶'))->divorced()->partner(),
            Relationship::fixed(...$this->zh('未婚妻'))->engaged()->partner()->female(),
            Relationship::fixed(...$this->zh('未婚夫'))->engaged()->partner()->male(),
            Relationship::fixed(...$this->zh('妻子'))->wife(),
            Relationship::fixed(...$this->zh('丈夫'))->husband(),
            Relationship::fixed(...$this->zh('配偶'))->spouse(),
            Relationship::fixed(...$this->zh('伴侶'))->partner(),
            // In-laws — spouse's parents
            Relationship::fixed(...$this->zh('婆婆'))->husband()->mother(),
            Relationship::fixed(...$this->zh('公公'))->husband()->father(),
            Relationship::fixed(...$this->zh('岳母'))->wife()->mother(),
            Relationship::fixed(...$this->zh('岳父'))->wife()->father(),
            Relationship::fixed(...$this->zh('公婆/岳父母'))->married()->spouse()->parent(),
            // In-laws — child's spouse
            Relationship::fixed(...$this->zh('兒媳'))->son()->wife(),
            Relationship::fixed(...$this->zh('女婿'))->daughter()->husband(),
            Relationship::fixed(...$this->zh('兒媳'))->child()->wife(),
            Relationship::fixed(...$this->zh('女婿'))->child()->husband(),
            // In-laws — spouse's siblings
            Relationship::fixed(...$this->zh('姑子'))->husband()->sister(),
            Relationship::fixed(...$this->zh('夫之兄弟'))->husband()->brother(),
            Relationship::fixed(...$this->zh('姨子'))->wife()->sister(),
            Relationship::fixed(...$this->zh('舅子'))->wife()->brother(),
            // In-laws — sibling's spouse
            Relationship::fixed(...$this->zh('嫂子'))->brother()->wife(),
            Relationship::fixed(...$this->zh('姐夫'))->sister()->husband(),
            // Grandparents — paternal
            Relationship::fixed(...$this->zh('奶奶'))->father()->mother(),
            Relationship::fixed(...$this->zh('爺爺'))->father()->father(),
            // Grandparents — maternal
            Relationship::fixed(...$this->zh('外婆'))->mother()->mother(),
            Relationship::fixed(...$this->zh('外公'))->mother()->father(),
            // Grandparents — generic
            Relationship::fixed(...$this->zh('祖父母'))->parent()->parent(),
            // Grandchildren — son's children
            Relationship::fixed(...$this->zh('孫女'))->son()->daughter(),
            Relationship::fixed(...$this->zh('孫子'))->son()->son(),
            // Grandchildren — daughter's children
            Relationship::fixed(...$this->zh('外孫女'))->daughter()->daughter(),
            Relationship::fixed(...$this->zh('外孫'))->daughter()->son(),
            // Grandchildren — generic
            Relationship::fixed(...$this->zh('孫輩'))->child()->child(),
            // Aunts/Uncles — paternal
            Relationship::fixed(...$this->zh('姑姑'))->father()->sister(),
            Relationship::fixed(...$this->zh('叔伯'))->father()->brother(),
            // Aunts/Uncles — maternal
            Relationship::fixed(...$this->zh('姨媽'))->mother()->sister(),
            Relationship::fixed(...$this->zh('舅舅'))->mother()->brother(),
            // Aunts/Uncles — generic
            Relationship::fixed(...$this->zh('姑姨'))->parent()->sister(),
            Relationship::fixed(...$this->zh('叔舅'))->parent()->brother(),
            // Uncle/aunt's spouses
            Relationship::fixed(...$this->zh('姑父'))->father()->sister()->husband(),
            Relationship::fixed(...$this->zh('嬸母'))->father()->brother()->wife(),
            Relationship::fixed(...$this->zh('姨父'))->mother()->sister()->husband(),
            Relationship::fixed(...$this->zh('舅媽'))->mother()->brother()->wife(),
            // Nieces/Nephews — brother's children
            Relationship::fixed(...$this->zh('姪女'))->brother()->daughter(),
            Relationship::fixed(...$this->zh('姪子'))->brother()->son(),
            // Nieces/Nephews — sister's children
            Relationship::fixed(...$this->zh('外甥女'))->sister()->daughter(),
            Relationship::fixed(...$this->zh('外甥'))->sister()->son(),
            // Nieces/Nephews — generic
            Relationship::fixed(...$this->zh('姪子女'))->sibling()->child(),
            // Cousins — paternal uncle's children (堂) with older/younger
            Relationship::fixed(...$this->zh('堂姐'))->older()->father()->brother()->daughter(),
            Relationship::fixed(...$this->zh('堂妹'))->younger()->father()->brother()->daughter(),
            Relationship::fixed(...$this->zh('堂哥'))->older()->father()->brother()->son(),
            Relationship::fixed(...$this->zh('堂弟'))->younger()->father()->brother()->son(),
            Relationship::fixed(...$this->zh('堂姐妹'))->father()->brother()->daughter(),
            Relationship::fixed(...$this->zh('堂兄弟'))->father()->brother()->son(),
            // Cousins — 表 (father's sister's or mother's siblings' children) with older/younger
            Relationship::fixed(...$this->zh('表姐'))->older()->father()->sister()->daughter(),
            Relationship::fixed(...$this->zh('表妹'))->younger()->father()->sister()->daughter(),
            Relationship::fixed(...$this->zh('表哥'))->older()->father()->sister()->son(),
            Relationship::fixed(...$this->zh('表弟'))->younger()->father()->sister()->son(),
            Relationship::fixed(...$this->zh('表姐'))->older()->mother()->sibling()->daughter(),
            Relationship::fixed(...$this->zh('表妹'))->younger()->mother()->sibling()->daughter(),
            Relationship::fixed(...$this->zh('表哥'))->older()->mother()->sibling()->son(),
            Relationship::fixed(...$this->zh('表弟'))->younger()->mother()->sibling()->son(),
            Relationship::fixed(...$this->zh('表姐妹'))->father()->sister()->daughter(),
            Relationship::fixed(...$this->zh('表兄弟'))->father()->sister()->son(),
            Relationship::fixed(...$this->zh('表姐妹'))->mother()->sibling()->daughter(),
            Relationship::fixed(...$this->zh('表兄弟'))->mother()->sibling()->son(),
            // Cousins — generic fallback
            Relationship::fixed(...$this->zh('堂/表親'))->parent()->sibling()->child(),
            // Dynamic: great-grandparents
            Relationship::dynamic(fn (int $n) => match ($n) {
                3       => $this->zh('曾祖母'),
                4       => $this->zh('高祖母'),
                default => $this->zh(($n - 2) . '世祖母'),
            })->ancestor()->female(),
            Relationship::dynamic(fn (int $n) => match ($n) {
                3       => $this->zh('曾祖父'),
                4       => $this->zh('高祖父'),
                default => $this->zh(($n - 2) . '世祖父'),
            })->ancestor()->male(),
            Relationship::dynamic(fn (int $n) => match ($n) {
                3       => $this->zh('曾祖'),
                4       => $this->zh('高祖'),
                default => $this->zh(($n - 2) . '世祖'),
            })->ancestor(),
            // Dynamic: great-grandchildren
            Relationship::dynamic(fn (int $n) => match ($n) {
                3       => $this->zh('曾孫女'),
                4       => $this->zh('玄孫女'),
                default => $this->zh(($n - 2) . '世孫女'),
            })->descendant()->female(),
            Relationship::dynamic(fn (int $n) => match ($n) {
                3       => $this->zh('曾孫'),
                4       => $this->zh('玄孫'),
                default => $this->zh(($n - 2) . '世孫'),
            })->descendant()->male(),
            Relationship::dynamic(fn (int $n) => match ($n) {
                3       => $this->zh('曾孫輩'),
                4       => $this->zh('玄孫輩'),
                default => $this->zh(($n - 2) . '世孫輩'),
            })->descendant(),
            // Dynamic: great-aunts/uncles
            Relationship::dynamic(fn (int $n) => $this->zh($n . '世姑姨'))->ancestor()->sister(),
            Relationship::dynamic(fn (int $n) => $this->zh($n . '世叔舅'))->ancestor()->brother(),
            // Dynamic: great-nieces/nephews
            Relationship::dynamic(fn (int $n) => $this->zh($n . '世姪女'))->sibling()->descendant()->female(),
            Relationship::dynamic(fn (int $n) => $this->zh($n . '世姪子'))->sibling()->descendant()->male(),
            Relationship::dynamic(fn (int $n) => $this->zh($n . '世姪'))->sibling()->descendant(),
        ];
    }
}
