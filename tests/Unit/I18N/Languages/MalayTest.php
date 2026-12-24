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

namespace Fisharebest\Webtrees\Tests\Unit\I18N\Languages;

use Fisharebest\Webtrees\Contracts\LanguageInterface;
use Fisharebest\Webtrees\Enums\Script;
use Fisharebest\Webtrees\Enums\TextDirection;
use Fisharebest\Webtrees\Enums\Weekday;
use Fisharebest\Webtrees\I18N\Languages\Malay;
use Fisharebest\Webtrees\Report\PaperSize;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Malay::class)]
class MalayTest extends AbstractLanguageTestCase
{
    protected static function language(): LanguageInterface
    {
        return new Malay();
    }

    public function testScript(): void
    {
        self::assertSame(Script::Latn, self::language()->script());
    }

    public function testFirstDay(): void
    {
        self::assertSame(Weekday::Monday, self::language()->firstDay());
    }
    public function testPaperSize(): void
    {
        self::assertSame(PaperSize::A4, self::language()->paperSize());
    }

    public function testTextDirection(): void
    {
        self::assertSame(TextDirection::LTR, self::language()->textDirection());
    }

    public function testAlphabet(): void
    {
        self::assertSame([], self::language()->alphabet());
    }
    public function testLanguageTag(): void
    {
        self::assertSame('ms', self::language()->languageTag());
    }
    public function testEndonym(): void
    {
        self::assertSame('Melayu', self::language()->endonym());
    }


    public function testStrtolower(): void
    {
        self::assertSame('abc', self::language()->strtolower('Abc'));
        self::assertSame('école', self::language()->strtolower('ÉCOLE'));
    }

    public function testStrtoupper(): void
    {
        self::assertSame('ABC', self::language()->strtoupper('Abc'));
        self::assertSame('ÉCOLE', self::language()->strtoupper('école'));
    }
    public function testDigits(): void
    {
        self::assertSame('-123,456.0789', self::language()->digits('-123,456.0789'));
    }
    public function testNumber(): void
    {
        self::assertSame('-123,456.0789', self::language()->number(-123456.0789));
    }

    public function testPercentage(): void
    {
        self::assertSame('-123,456.0789%', self::language()->percentage(-1234.560789));
    }

    protected static function expectedDateOrder(): string
    {
        return 'DMY';
    }



    public static function dateProvider(): array
    {
        return [
            ['15 JAN 2000', '15 Januari 2000'],
            ['JAN 2000', 'Januari 2000'],
            ['ABT JAN 2000', 'about Januari 2000'],
            ['FROM JAN 2000', 'from Januari 2000'],
            ['AFT JAN 2000', 'after Januari 2000'],
            ['BEF JAN 2000', 'before Januari 2000'],
            ['15 FEB 2000', '15 Februari 2000'],
            ['FEB 2000', 'Februari 2000'],
            ['ABT FEB 2000', 'about Februari 2000'],
            ['FROM FEB 2000', 'from Februari 2000'],
            ['AFT FEB 2000', 'after Februari 2000'],
            ['BEF FEB 2000', 'before Februari 2000'],
            ['15 MAR 2000', '15 Mac 2000'],
            ['MAR 2000', 'Mac 2000'],
            ['ABT MAR 2000', 'about Mac 2000'],
            ['FROM MAR 2000', 'from Mac 2000'],
            ['AFT MAR 2000', 'after Mac 2000'],
            ['BEF MAR 2000', 'before Mac 2000'],
            ['15 APR 2000', '15 April 2000'],
            ['APR 2000', 'April 2000'],
            ['ABT APR 2000', 'about April 2000'],
            ['FROM APR 2000', 'from April 2000'],
            ['AFT APR 2000', 'after April 2000'],
            ['BEF APR 2000', 'before April 2000'],
            ['15 MAY 2000', '15 Mei 2000'],
            ['MAY 2000', 'Mei 2000'],
            ['ABT MAY 2000', 'about Mei 2000'],
            ['FROM MAY 2000', 'from Mei 2000'],
            ['AFT MAY 2000', 'after Mei 2000'],
            ['BEF MAY 2000', 'before Mei 2000'],
            ['15 JUN 2000', '15 Jun 2000'],
            ['JUN 2000', 'Jun 2000'],
            ['ABT JUN 2000', 'about Jun 2000'],
            ['FROM JUN 2000', 'from Jun 2000'],
            ['AFT JUN 2000', 'after Jun 2000'],
            ['BEF JUN 2000', 'before Jun 2000'],
            ['15 JUL 2000', '15 Julai 2000'],
            ['JUL 2000', 'Julai 2000'],
            ['ABT JUL 2000', 'about Julai 2000'],
            ['FROM JUL 2000', 'from Julai 2000'],
            ['AFT JUL 2000', 'after Julai 2000'],
            ['BEF JUL 2000', 'before Julai 2000'],
            ['15 AUG 2000', '15 Ogos 2000'],
            ['AUG 2000', 'Ogos 2000'],
            ['ABT AUG 2000', 'about Ogos 2000'],
            ['FROM AUG 2000', 'from Ogos 2000'],
            ['AFT AUG 2000', 'after Ogos 2000'],
            ['BEF AUG 2000', 'before Ogos 2000'],
            ['15 SEP 2000', '15 September 2000'],
            ['SEP 2000', 'September 2000'],
            ['ABT SEP 2000', 'about September 2000'],
            ['FROM SEP 2000', 'from September 2000'],
            ['AFT SEP 2000', 'after September 2000'],
            ['BEF SEP 2000', 'before September 2000'],
            ['15 OCT 2000', '15 Oktober 2000'],
            ['OCT 2000', 'Oktober 2000'],
            ['ABT OCT 2000', 'about Oktober 2000'],
            ['FROM OCT 2000', 'from Oktober 2000'],
            ['AFT OCT 2000', 'after Oktober 2000'],
            ['BEF OCT 2000', 'before Oktober 2000'],
            ['15 NOV 2000', '15 November 2000'],
            ['NOV 2000', 'November 2000'],
            ['ABT NOV 2000', 'about November 2000'],
            ['FROM NOV 2000', 'from November 2000'],
            ['AFT NOV 2000', 'after November 2000'],
            ['BEF NOV 2000', 'before November 2000'],
            ['15 DEC 2000', '15 Disember 2000'],
            ['DEC 2000', 'Disember 2000'],
            ['ABT DEC 2000', 'about Disember 2000'],
            ['FROM DEC 2000', 'from Disember 2000'],
            ['AFT DEC 2000', 'after Disember 2000'],
            ['BEF DEC 2000', 'before Disember 2000'],
            ['2000', '2000'],
            ['ABT 15 JAN 2000', 'about 15 Januari 2000'],
            ['CAL 15 JAN 2000', 'calculated 15 Januari 2000'],
            ['EST 15 JAN 2000', 'estimated 15 Januari 2000'],
            ['BEF 15 JAN 2000', 'before 15 Januari 2000'],
            ['AFT 15 JAN 2000', 'after 15 Januari 2000'],
            ['FROM 15 JAN 2000', 'from 15 Januari 2000'],
            ['TO 15 JAN 2000', 'to 15 Januari 2000'],
            ['BET 15 JAN 2000 AND 15 FEB 2000', 'between 15 Januari 2000 and 15 Februari 2000'],
            ['FROM 15 JAN 2000 TO 15 FEB 2000', 'from 15 Januari 2000 to 15 Februari 2000'],
            ['INT 15 JAN 2000', 'interpreted 15 Januari 2000'],
            ['@#DJULIAN@ 15 JAN 1700', '15 Januari 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ JAN 1700', 'Januari 1700  Sebelum Tahun Masihi'],
            ['ABT @#DJULIAN@ JAN 1700', 'about Januari 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ JAN 1700', 'from Januari 1700  Sebelum Tahun Masihi'],
            ['AFT @#DJULIAN@ JAN 1700', 'after Januari 1700  Sebelum Tahun Masihi'],
            ['BEF @#DJULIAN@ JAN 1700', 'before Januari 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ 15 FEB 1700', '15 Februari 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ FEB 1700', 'Februari 1700  Sebelum Tahun Masihi'],
            ['ABT @#DJULIAN@ FEB 1700', 'about Februari 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ FEB 1700', 'from Februari 1700  Sebelum Tahun Masihi'],
            ['AFT @#DJULIAN@ FEB 1700', 'after Februari 1700  Sebelum Tahun Masihi'],
            ['BEF @#DJULIAN@ FEB 1700', 'before Februari 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ 15 MAR 1700', '15 Mac 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ MAR 1700', 'Mac 1700  Sebelum Tahun Masihi'],
            ['ABT @#DJULIAN@ MAR 1700', 'about Mac 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ MAR 1700', 'from Mac 1700  Sebelum Tahun Masihi'],
            ['AFT @#DJULIAN@ MAR 1700', 'after Mac 1700  Sebelum Tahun Masihi'],
            ['BEF @#DJULIAN@ MAR 1700', 'before Mac 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ 15 APR 1700', '15 April 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ 14 APR 1645/46', '14 April 1645/46  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ APR 1700', 'April 1700  Sebelum Tahun Masihi'],
            ['ABT @#DJULIAN@ APR 1700', 'about April 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ APR 1700', 'from April 1700  Sebelum Tahun Masihi'],
            ['AFT @#DJULIAN@ APR 1700', 'after April 1700  Sebelum Tahun Masihi'],
            ['BEF @#DJULIAN@ APR 1700', 'before April 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ 15 MAY 1700', '15 Mei 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ MAY 1700', 'Mei 1700  Sebelum Tahun Masihi'],
            ['ABT @#DJULIAN@ MAY 1700', 'about Mei 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ MAY 1700', 'from Mei 1700  Sebelum Tahun Masihi'],
            ['AFT @#DJULIAN@ MAY 1700', 'after Mei 1700  Sebelum Tahun Masihi'],
            ['BEF @#DJULIAN@ MAY 1700', 'before Mei 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ 15 JUN 1700', '15 Jun 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ JUN 1700', 'Jun 1700  Sebelum Tahun Masihi'],
            ['ABT @#DJULIAN@ JUN 1700', 'about Jun 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ JUN 1700', 'from Jun 1700  Sebelum Tahun Masihi'],
            ['AFT @#DJULIAN@ JUN 1700', 'after Jun 1700  Sebelum Tahun Masihi'],
            ['BEF @#DJULIAN@ JUN 1700', 'before Jun 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ 15 JUL 1700', '15 Julai 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ JUL 1700', 'Julai 1700  Sebelum Tahun Masihi'],
            ['ABT @#DJULIAN@ JUL 1700', 'about Julai 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ JUL 1700', 'from Julai 1700  Sebelum Tahun Masihi'],
            ['AFT @#DJULIAN@ JUL 1700', 'after Julai 1700  Sebelum Tahun Masihi'],
            ['BEF @#DJULIAN@ JUL 1700', 'before Julai 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ 15 AUG 1700', '15 Ogos 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ AUG 1700', 'Ogos 1700  Sebelum Tahun Masihi'],
            ['ABT @#DJULIAN@ AUG 1700', 'about Ogos 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ AUG 1700', 'from Ogos 1700  Sebelum Tahun Masihi'],
            ['AFT @#DJULIAN@ AUG 1700', 'after Ogos 1700  Sebelum Tahun Masihi'],
            ['BEF @#DJULIAN@ AUG 1700', 'before Ogos 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ 15 SEP 1700', '15 September 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ SEP 1700', 'September 1700  Sebelum Tahun Masihi'],
            ['ABT @#DJULIAN@ SEP 1700', 'about September 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ SEP 1700', 'from September 1700  Sebelum Tahun Masihi'],
            ['AFT @#DJULIAN@ SEP 1700', 'after September 1700  Sebelum Tahun Masihi'],
            ['BEF @#DJULIAN@ SEP 1700', 'before September 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ 15 OCT 1700', '15 Oktober 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ OCT 1700', 'Oktober 1700  Sebelum Tahun Masihi'],
            ['ABT @#DJULIAN@ OCT 1700', 'about Oktober 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ OCT 1700', 'from Oktober 1700  Sebelum Tahun Masihi'],
            ['AFT @#DJULIAN@ OCT 1700', 'after Oktober 1700  Sebelum Tahun Masihi'],
            ['BEF @#DJULIAN@ OCT 1700', 'before Oktober 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ 15 NOV 1700', '15 November 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ NOV 1700', 'November 1700  Sebelum Tahun Masihi'],
            ['ABT @#DJULIAN@ NOV 1700', 'about November 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ NOV 1700', 'from November 1700  Sebelum Tahun Masihi'],
            ['AFT @#DJULIAN@ NOV 1700', 'after November 1700  Sebelum Tahun Masihi'],
            ['BEF @#DJULIAN@ NOV 1700', 'before November 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ 15 DEC 1700', '15 Disember 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ DEC 1700', 'Disember 1700  Sebelum Tahun Masihi'],
            ['ABT @#DJULIAN@ DEC 1700', 'about Disember 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ DEC 1700', 'from Disember 1700  Sebelum Tahun Masihi'],
            ['AFT @#DJULIAN@ DEC 1700', 'after Disember 1700  Sebelum Tahun Masihi'],
            ['BEF @#DJULIAN@ DEC 1700', 'before Disember 1700  Sebelum Tahun Masihi'],
            ['@#DJULIAN@ 1700', '1700  Sebelum Tahun Masihi'],
            ['ABT @#DJULIAN@ 15 JAN 1700', 'about 15 Januari 1700  Sebelum Tahun Masihi'],
            ['CAL @#DJULIAN@ 15 JAN 1700', 'calculated 15 Januari 1700  Sebelum Tahun Masihi'],
            ['EST @#DJULIAN@ 15 JAN 1700', 'estimated 15 Januari 1700  Sebelum Tahun Masihi'],
            ['BEF @#DJULIAN@ 15 JAN 1700', 'before 15 Januari 1700  Sebelum Tahun Masihi'],
            ['AFT @#DJULIAN@ 15 JAN 1700', 'after 15 Januari 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ 15 JAN 1700', 'from 15 Januari 1700  Sebelum Tahun Masihi'],
            ['TO @#DJULIAN@ 15 JAN 1700', 'to 15 Januari 1700  Sebelum Tahun Masihi'],
            ['BET @#DJULIAN@ 15 JAN 1700 AND @#DJULIAN@ 15 FEB 1700', 'between 15 Januari 1700  Sebelum Tahun Masihi and 15 Februari 1700  Sebelum Tahun Masihi'],
            ['FROM @#DJULIAN@ 15 JAN 1700 TO @#DJULIAN@ 15 FEB 1700', 'from 15 Januari 1700  Sebelum Tahun Masihi to 15 Februari 1700  Sebelum Tahun Masihi'],
            ['INT @#DJULIAN@ 15 JAN 1700', 'interpreted 15 Januari 1700  Sebelum Tahun Masihi'],
            ['@#DHEBREW@ 15 TSH 5765', '15 Tishrei 5765'],
            ['@#DHEBREW@ TSH 5765', 'Tishrei 5765'],
            ['ABT @#DHEBREW@ TSH 5765', 'about Tishrei 5765'],
            ['FROM @#DHEBREW@ TSH 5765', 'from Tishrei 5765'],
            ['AFT @#DHEBREW@ TSH 5765', 'after Tishrei 5765'],
            ['BEF @#DHEBREW@ TSH 5765', 'before Tishrei 5765'],
            ['@#DHEBREW@ 15 CSH 5765', '15 Heshvan 5765'],
            ['@#DHEBREW@ CSH 5765', 'Heshvan 5765'],
            ['ABT @#DHEBREW@ CSH 5765', 'about Heshvan 5765'],
            ['FROM @#DHEBREW@ CSH 5765', 'from Heshvan 5765'],
            ['AFT @#DHEBREW@ CSH 5765', 'after Heshvan 5765'],
            ['BEF @#DHEBREW@ CSH 5765', 'before Heshvan 5765'],
            ['@#DHEBREW@ 15 KSL 5765', '15 Kislev 5765'],
            ['@#DHEBREW@ KSL 5765', 'Kislev 5765'],
            ['ABT @#DHEBREW@ KSL 5765', 'about Kislev 5765'],
            ['FROM @#DHEBREW@ KSL 5765', 'from Kislev 5765'],
            ['AFT @#DHEBREW@ KSL 5765', 'after Kislev 5765'],
            ['BEF @#DHEBREW@ KSL 5765', 'before Kislev 5765'],
            ['@#DHEBREW@ 15 TVT 5765', '15 Tevet 5765'],
            ['@#DHEBREW@ TVT 5765', 'Tevet 5765'],
            ['ABT @#DHEBREW@ TVT 5765', 'about Tevet 5765'],
            ['FROM @#DHEBREW@ TVT 5765', 'from Tevet 5765'],
            ['AFT @#DHEBREW@ TVT 5765', 'after Tevet 5765'],
            ['BEF @#DHEBREW@ TVT 5765', 'before Tevet 5765'],
            ['@#DHEBREW@ 15 SHV 5765', '15 Shevat 5765'],
            ['@#DHEBREW@ SHV 5765', 'Shevat 5765'],
            ['ABT @#DHEBREW@ SHV 5765', 'about Shevat 5765'],
            ['FROM @#DHEBREW@ SHV 5765', 'from Shevat 5765'],
            ['AFT @#DHEBREW@ SHV 5765', 'after Shevat 5765'],
            ['BEF @#DHEBREW@ SHV 5765', 'before Shevat 5765'],
            ['@#DHEBREW@ 15 ADR 5765', '15 Adar I 5765'],
            ['@#DHEBREW@ ADR 5765', 'Adar I 5765'],
            ['ABT @#DHEBREW@ ADR 5765', 'about Adar I 5765'],
            ['FROM @#DHEBREW@ ADR 5765', 'from Adar I 5765'],
            ['AFT @#DHEBREW@ ADR 5765', 'after Adar I 5765'],
            ['BEF @#DHEBREW@ ADR 5765', 'before Adar I 5765'],
            ['@#DHEBREW@ 15 ADS 5765', '15 Adar II 5765'],
            ['@#DHEBREW@ ADS 5765', 'Adar II 5765'],
            ['ABT @#DHEBREW@ ADS 5765', 'about Adar II 5765'],
            ['FROM @#DHEBREW@ ADS 5765', 'from Adar II 5765'],
            ['AFT @#DHEBREW@ ADS 5765', 'after Adar II 5765'],
            ['BEF @#DHEBREW@ ADS 5765', 'before Adar II 5765'],
            ['@#DHEBREW@ 15 NSN 5765', '15 Nissan 5765'],
            ['@#DHEBREW@ NSN 5765', 'Nissan 5765'],
            ['ABT @#DHEBREW@ NSN 5765', 'about Nissan 5765'],
            ['FROM @#DHEBREW@ NSN 5765', 'from Nissan 5765'],
            ['AFT @#DHEBREW@ NSN 5765', 'after Nissan 5765'],
            ['BEF @#DHEBREW@ NSN 5765', 'before Nissan 5765'],
            ['@#DHEBREW@ 15 IYR 5765', '15 Iyar 5765'],
            ['@#DHEBREW@ IYR 5765', 'Iyar 5765'],
            ['ABT @#DHEBREW@ IYR 5765', 'about Iyar 5765'],
            ['FROM @#DHEBREW@ IYR 5765', 'from Iyar 5765'],
            ['AFT @#DHEBREW@ IYR 5765', 'after Iyar 5765'],
            ['BEF @#DHEBREW@ IYR 5765', 'before Iyar 5765'],
            ['@#DHEBREW@ 15 SVN 5765', '15 Sivan 5765'],
            ['@#DHEBREW@ SVN 5765', 'Sivan 5765'],
            ['ABT @#DHEBREW@ SVN 5765', 'about Sivan 5765'],
            ['FROM @#DHEBREW@ SVN 5765', 'from Sivan 5765'],
            ['AFT @#DHEBREW@ SVN 5765', 'after Sivan 5765'],
            ['BEF @#DHEBREW@ SVN 5765', 'before Sivan 5765'],
            ['@#DHEBREW@ 15 TMZ 5765', '15 Tamuz 5765'],
            ['@#DHEBREW@ TMZ 5765', 'Tamuz 5765'],
            ['ABT @#DHEBREW@ TMZ 5765', 'about Tamuz 5765'],
            ['FROM @#DHEBREW@ TMZ 5765', 'from Tamuz 5765'],
            ['AFT @#DHEBREW@ TMZ 5765', 'after Tamuz 5765'],
            ['BEF @#DHEBREW@ TMZ 5765', 'before Tamuz 5765'],
            ['@#DHEBREW@ 15 AAV 5765', '15 Av 5765'],
            ['@#DHEBREW@ AAV 5765', 'Av 5765'],
            ['ABT @#DHEBREW@ AAV 5765', 'about Av 5765'],
            ['FROM @#DHEBREW@ AAV 5765', 'from Av 5765'],
            ['AFT @#DHEBREW@ AAV 5765', 'after Av 5765'],
            ['BEF @#DHEBREW@ AAV 5765', 'before Av 5765'],
            ['@#DHEBREW@ 15 ELL 5765', '15 Elul 5765'],
            ['@#DHEBREW@ ELL 5765', 'Elul 5765'],
            ['ABT @#DHEBREW@ ELL 5765', 'about Elul 5765'],
            ['FROM @#DHEBREW@ ELL 5765', 'from Elul 5765'],
            ['AFT @#DHEBREW@ ELL 5765', 'after Elul 5765'],
            ['BEF @#DHEBREW@ ELL 5765', 'before Elul 5765'],
            ['@#DHEBREW@ 5765', '5765'],
            ['ABT @#DHEBREW@ 15 TSH 5765', 'about 15 Tishrei 5765'],
            ['CAL @#DHEBREW@ 15 TSH 5765', 'calculated 15 Tishrei 5765'],
            ['EST @#DHEBREW@ 15 TSH 5765', 'estimated 15 Tishrei 5765'],
            ['BEF @#DHEBREW@ 15 TSH 5765', 'before 15 Tishrei 5765'],
            ['AFT @#DHEBREW@ 15 TSH 5765', 'after 15 Tishrei 5765'],
            ['FROM @#DHEBREW@ 15 TSH 5765', 'from 15 Tishrei 5765'],
            ['TO @#DHEBREW@ 15 TSH 5765', 'to 15 Tishrei 5765'],
            ['BET @#DHEBREW@ 15 TSH 5765 AND @#DHEBREW@ 15 CSH 5765', 'between 15 Tishrei 5765 and 15 Heshvan 5765'],
            ['FROM @#DHEBREW@ 15 TSH 5765 TO @#DHEBREW@ 15 CSH 5765', 'from 15 Tishrei 5765 to 15 Heshvan 5765'],
            ['INT @#DHEBREW@ 15 TSH 5765', 'interpreted 15 Tishrei 5765'],
            ['@#DFRENCH R@ 15 VEND 12', '15 Vendémiaire An XII'],
            ['@#DFRENCH R@ VEND 12', 'Vendémiaire An XII'],
            ['ABT @#DFRENCH R@ VEND 12', 'about Vendémiaire An XII'],
            ['FROM @#DFRENCH R@ VEND 12', 'from Vendémiaire An XII'],
            ['AFT @#DFRENCH R@ VEND 12', 'after Vendémiaire An XII'],
            ['BEF @#DFRENCH R@ VEND 12', 'before Vendémiaire An XII'],
            ['@#DFRENCH R@ 15 BRUM 12', '15 Brumaire An XII'],
            ['@#DFRENCH R@ BRUM 12', 'Brumaire An XII'],
            ['ABT @#DFRENCH R@ BRUM 12', 'about Brumaire An XII'],
            ['FROM @#DFRENCH R@ BRUM 12', 'from Brumaire An XII'],
            ['AFT @#DFRENCH R@ BRUM 12', 'after Brumaire An XII'],
            ['BEF @#DFRENCH R@ BRUM 12', 'before Brumaire An XII'],
            ['@#DFRENCH R@ 15 FRIM 12', '15 Frimaire An XII'],
            ['@#DFRENCH R@ FRIM 12', 'Frimaire An XII'],
            ['ABT @#DFRENCH R@ FRIM 12', 'about Frimaire An XII'],
            ['FROM @#DFRENCH R@ FRIM 12', 'from Frimaire An XII'],
            ['AFT @#DFRENCH R@ FRIM 12', 'after Frimaire An XII'],
            ['BEF @#DFRENCH R@ FRIM 12', 'before Frimaire An XII'],
            ['@#DFRENCH R@ 15 NIVO 12', '15 Nivôse An XII'],
            ['@#DFRENCH R@ NIVO 12', 'Nivôse An XII'],
            ['ABT @#DFRENCH R@ NIVO 12', 'about Nivôse An XII'],
            ['FROM @#DFRENCH R@ NIVO 12', 'from Nivôse An XII'],
            ['AFT @#DFRENCH R@ NIVO 12', 'after Nivôse An XII'],
            ['BEF @#DFRENCH R@ NIVO 12', 'before Nivôse An XII'],
            ['@#DFRENCH R@ 15 PLUV 12', '15 Pluviôse An XII'],
            ['@#DFRENCH R@ PLUV 12', 'Pluviôse An XII'],
            ['ABT @#DFRENCH R@ PLUV 12', 'about Pluviôse An XII'],
            ['FROM @#DFRENCH R@ PLUV 12', 'from Pluviôse An XII'],
            ['AFT @#DFRENCH R@ PLUV 12', 'after Pluviôse An XII'],
            ['BEF @#DFRENCH R@ PLUV 12', 'before Pluviôse An XII'],
            ['@#DFRENCH R@ 15 VENT 12', '15 Ventôse An XII'],
            ['@#DFRENCH R@ VENT 12', 'Ventôse An XII'],
            ['ABT @#DFRENCH R@ VENT 12', 'about Ventôse An XII'],
            ['FROM @#DFRENCH R@ VENT 12', 'from Ventôse An XII'],
            ['AFT @#DFRENCH R@ VENT 12', 'after Ventôse An XII'],
            ['BEF @#DFRENCH R@ VENT 12', 'before Ventôse An XII'],
            ['@#DFRENCH R@ 15 GERM 12', '15 Germinal An XII'],
            ['@#DFRENCH R@ GERM 12', 'Germinal An XII'],
            ['ABT @#DFRENCH R@ GERM 12', 'about Germinal An XII'],
            ['FROM @#DFRENCH R@ GERM 12', 'from Germinal An XII'],
            ['AFT @#DFRENCH R@ GERM 12', 'after Germinal An XII'],
            ['BEF @#DFRENCH R@ GERM 12', 'before Germinal An XII'],
            ['@#DFRENCH R@ 15 FLOR 12', '15 Floréal An XII'],
            ['@#DFRENCH R@ FLOR 12', 'Floréal An XII'],
            ['ABT @#DFRENCH R@ FLOR 12', 'about Floréal An XII'],
            ['FROM @#DFRENCH R@ FLOR 12', 'from Floréal An XII'],
            ['AFT @#DFRENCH R@ FLOR 12', 'after Floréal An XII'],
            ['BEF @#DFRENCH R@ FLOR 12', 'before Floréal An XII'],
            ['@#DFRENCH R@ 15 PRAI 12', '15 Prairial An XII'],
            ['@#DFRENCH R@ PRAI 12', 'Prairial An XII'],
            ['ABT @#DFRENCH R@ PRAI 12', 'about Prairial An XII'],
            ['FROM @#DFRENCH R@ PRAI 12', 'from Prairial An XII'],
            ['AFT @#DFRENCH R@ PRAI 12', 'after Prairial An XII'],
            ['BEF @#DFRENCH R@ PRAI 12', 'before Prairial An XII'],
            ['@#DFRENCH R@ 15 MESS 12', '15 Messidor An XII'],
            ['@#DFRENCH R@ MESS 12', 'Messidor An XII'],
            ['ABT @#DFRENCH R@ MESS 12', 'about Messidor An XII'],
            ['FROM @#DFRENCH R@ MESS 12', 'from Messidor An XII'],
            ['AFT @#DFRENCH R@ MESS 12', 'after Messidor An XII'],
            ['BEF @#DFRENCH R@ MESS 12', 'before Messidor An XII'],
            ['@#DFRENCH R@ 15 THER 12', '15 Thermidor An XII'],
            ['@#DFRENCH R@ THER 12', 'Thermidor An XII'],
            ['ABT @#DFRENCH R@ THER 12', 'about Thermidor An XII'],
            ['FROM @#DFRENCH R@ THER 12', 'from Thermidor An XII'],
            ['AFT @#DFRENCH R@ THER 12', 'after Thermidor An XII'],
            ['BEF @#DFRENCH R@ THER 12', 'before Thermidor An XII'],
            ['@#DFRENCH R@ 15 FRUC 12', '15 Fructidor An XII'],
            ['@#DFRENCH R@ FRUC 12', 'Fructidor An XII'],
            ['ABT @#DFRENCH R@ FRUC 12', 'about Fructidor An XII'],
            ['FROM @#DFRENCH R@ FRUC 12', 'from Fructidor An XII'],
            ['AFT @#DFRENCH R@ FRUC 12', 'after Fructidor An XII'],
            ['BEF @#DFRENCH R@ FRUC 12', 'before Fructidor An XII'],
            ['@#DFRENCH R@ 15 COMP 12', '15 jours complémentaires An XII'],
            ['@#DFRENCH R@ COMP 12', 'jours complémentaires An XII'],
            ['ABT @#DFRENCH R@ COMP 12', 'about jours complémentaires An XII'],
            ['FROM @#DFRENCH R@ COMP 12', 'from jours complémentaires An XII'],
            ['AFT @#DFRENCH R@ COMP 12', 'after jours complémentaires An XII'],
            ['BEF @#DFRENCH R@ COMP 12', 'before jours complémentaires An XII'],
            ['@#DFRENCH R@ 12', 'An XII'],
            ['ABT @#DFRENCH R@ 15 VEND 12', 'about 15 Vendémiaire An XII'],
            ['CAL @#DFRENCH R@ 15 VEND 12', 'calculated 15 Vendémiaire An XII'],
            ['EST @#DFRENCH R@ 15 VEND 12', 'estimated 15 Vendémiaire An XII'],
            ['BEF @#DFRENCH R@ 15 VEND 12', 'before 15 Vendémiaire An XII'],
            ['AFT @#DFRENCH R@ 15 VEND 12', 'after 15 Vendémiaire An XII'],
            ['FROM @#DFRENCH R@ 15 VEND 12', 'from 15 Vendémiaire An XII'],
            ['TO @#DFRENCH R@ 15 VEND 12', 'to 15 Vendémiaire An XII'],
            ['BET @#DFRENCH R@ 15 VEND 12 AND @#DFRENCH R@ 15 BRUM 12', 'between 15 Vendémiaire An XII and 15 Brumaire An XII'],
            ['FROM @#DFRENCH R@ 15 VEND 12 TO @#DFRENCH R@ 15 BRUM 12', 'from 15 Vendémiaire An XII to 15 Brumaire An XII'],
            ['INT @#DFRENCH R@ 15 VEND 12', 'interpreted 15 Vendémiaire An XII'],
            ['@#DHIJRI@ 15 MUHAR 1425', '15 Muharram 1425'],
            ['@#DHIJRI@ MUHAR 1425', 'Muharram 1425'],
            ['ABT @#DHIJRI@ MUHAR 1425', 'about Muharram 1425'],
            ['FROM @#DHIJRI@ MUHAR 1425', 'from Muharram 1425'],
            ['AFT @#DHIJRI@ MUHAR 1425', 'after Muharram 1425'],
            ['BEF @#DHIJRI@ MUHAR 1425', 'before Muharram 1425'],
            ['@#DHIJRI@ 15 SAFAR 1425', '15 Safar 1425'],
            ['@#DHIJRI@ SAFAR 1425', 'Safar 1425'],
            ['ABT @#DHIJRI@ SAFAR 1425', 'about Safar 1425'],
            ['FROM @#DHIJRI@ SAFAR 1425', 'from Safar 1425'],
            ['AFT @#DHIJRI@ SAFAR 1425', 'after Safar 1425'],
            ['BEF @#DHIJRI@ SAFAR 1425', 'before Safar 1425'],
            ['@#DHIJRI@ 15 RABIA 1425', '15 Rabiulawal 1425'],
            ['@#DHIJRI@ RABIA 1425', 'Rabiulawal 1425'],
            ['ABT @#DHIJRI@ RABIA 1425', 'about Rabiulawal 1425'],
            ['FROM @#DHIJRI@ RABIA 1425', 'from Rabiulawal 1425'],
            ['AFT @#DHIJRI@ RABIA 1425', 'after Rabiulawal 1425'],
            ['BEF @#DHIJRI@ RABIA 1425', 'before Rabiulawal 1425'],
            ['@#DHIJRI@ 15 RABIT 1425', '15 Rabiulakhir 1425'],
            ['@#DHIJRI@ RABIT 1425', 'Rabiulakhir 1425'],
            ['ABT @#DHIJRI@ RABIT 1425', 'about Rabiulakhir 1425'],
            ['FROM @#DHIJRI@ RABIT 1425', 'from Rabiulakhir 1425'],
            ['AFT @#DHIJRI@ RABIT 1425', 'after Rabiulakhir 1425'],
            ['BEF @#DHIJRI@ RABIT 1425', 'before Rabiulakhir 1425'],
            ['@#DHIJRI@ 15 JUMAA 1425', '15 Jamadilawal 1425'],
            ['@#DHIJRI@ JUMAA 1425', 'Jamadilawal 1425'],
            ['ABT @#DHIJRI@ JUMAA 1425', 'about Jamadilawal 1425'],
            ['FROM @#DHIJRI@ JUMAA 1425', 'from Jamadilawal 1425'],
            ['AFT @#DHIJRI@ JUMAA 1425', 'after Jamadilawal 1425'],
            ['BEF @#DHIJRI@ JUMAA 1425', 'before Jamadilawal 1425'],
            ['@#DHIJRI@ 15 JUMAT 1425', '15 Jamadilakhir 1425'],
            ['@#DHIJRI@ JUMAT 1425', 'Jamadilakhir 1425'],
            ['ABT @#DHIJRI@ JUMAT 1425', 'about Jamadilakhir 1425'],
            ['FROM @#DHIJRI@ JUMAT 1425', 'from Jamadilakhir 1425'],
            ['AFT @#DHIJRI@ JUMAT 1425', 'after Jamadilakhir 1425'],
            ['BEF @#DHIJRI@ JUMAT 1425', 'before Jamadilakhir 1425'],
            ['@#DHIJRI@ 15 RAJAB 1425', '15 Rejab 1425'],
            ['@#DHIJRI@ RAJAB 1425', 'Rejab 1425'],
            ['ABT @#DHIJRI@ RAJAB 1425', 'about Rejab 1425'],
            ['FROM @#DHIJRI@ RAJAB 1425', 'from Rejab 1425'],
            ['AFT @#DHIJRI@ RAJAB 1425', 'after Rejab 1425'],
            ['BEF @#DHIJRI@ RAJAB 1425', 'before Rejab 1425'],
            ['@#DHIJRI@ 15 SHAAB 1425', '15 Syaaban 1425'],
            ['@#DHIJRI@ SHAAB 1425', 'Syaaban 1425'],
            ['ABT @#DHIJRI@ SHAAB 1425', 'about Syaaban 1425'],
            ['FROM @#DHIJRI@ SHAAB 1425', 'from Syaaban 1425'],
            ['AFT @#DHIJRI@ SHAAB 1425', 'after Syaaban 1425'],
            ['BEF @#DHIJRI@ SHAAB 1425', 'before Syaaban 1425'],
            ['@#DHIJRI@ 15 RAMAD 1425', '15 Ramadan 1425'],
            ['@#DHIJRI@ RAMAD 1425', 'Ramadan 1425'],
            ['ABT @#DHIJRI@ RAMAD 1425', 'about Ramadan 1425'],
            ['FROM @#DHIJRI@ RAMAD 1425', 'from Ramadan 1425'],
            ['AFT @#DHIJRI@ RAMAD 1425', 'after Ramadan 1425'],
            ['BEF @#DHIJRI@ RAMAD 1425', 'before Ramadan 1425'],
            ['@#DHIJRI@ 15 SHAWW 1425', '15 Syawal 1425'],
            ['@#DHIJRI@ SHAWW 1425', 'Syawal 1425'],
            ['ABT @#DHIJRI@ SHAWW 1425', 'about Syawal 1425'],
            ['FROM @#DHIJRI@ SHAWW 1425', 'from Syawal 1425'],
            ['AFT @#DHIJRI@ SHAWW 1425', 'after Syawal 1425'],
            ['BEF @#DHIJRI@ SHAWW 1425', 'before Syawal 1425'],
            ['@#DHIJRI@ 15 DHUAQ 1425', '15 Zulkaedah 1425'],
            ['@#DHIJRI@ DHUAQ 1425', 'Zulkaedah 1425'],
            ['ABT @#DHIJRI@ DHUAQ 1425', 'about Zulkaedah 1425'],
            ['FROM @#DHIJRI@ DHUAQ 1425', 'from Zulkaedah 1425'],
            ['AFT @#DHIJRI@ DHUAQ 1425', 'after Zulkaedah 1425'],
            ['BEF @#DHIJRI@ DHUAQ 1425', 'before Zulkaedah 1425'],
            ['@#DHIJRI@ 15 DHUAL 1425', '1425'],
            ['@#DHIJRI@ DHUAL 1425', '1425'],
            ['ABT @#DHIJRI@ DHUAL 1425', 'about 1425'],
            ['FROM @#DHIJRI@ DHUAL 1425', 'from 1425'],
            ['AFT @#DHIJRI@ DHUAL 1425', 'after 1425'],
            ['BEF @#DHIJRI@ DHUAL 1425', 'before 1425'],
            ['@#DHIJRI@ 1425', '1425'],
            ['ABT @#DHIJRI@ 15 MUHAR 1425', 'about 15 Muharram 1425'],
            ['CAL @#DHIJRI@ 15 MUHAR 1425', 'calculated 15 Muharram 1425'],
            ['EST @#DHIJRI@ 15 MUHAR 1425', 'estimated 15 Muharram 1425'],
            ['BEF @#DHIJRI@ 15 MUHAR 1425', 'before 15 Muharram 1425'],
            ['AFT @#DHIJRI@ 15 MUHAR 1425', 'after 15 Muharram 1425'],
            ['FROM @#DHIJRI@ 15 MUHAR 1425', 'from 15 Muharram 1425'],
            ['TO @#DHIJRI@ 15 MUHAR 1425', 'to 15 Muharram 1425'],
            ['BET @#DHIJRI@ 15 MUHAR 1425 AND @#DHIJRI@ 15 SAFAR 1425', 'between 15 Muharram 1425 and 15 Safar 1425'],
            ['FROM @#DHIJRI@ 15 MUHAR 1425 TO @#DHIJRI@ 15 SAFAR 1425', 'from 15 Muharram 1425 to 15 Safar 1425'],
            ['INT @#DHIJRI@ 15 MUHAR 1425', 'interpreted 15 Muharram 1425'],
            ['@#DJALALI@ 15 FARVA 1384', '15 Farvardin 1384'],
            ['@#DJALALI@ FARVA 1384', 'Farvardin 1384'],
            ['ABT @#DJALALI@ FARVA 1384', 'about Farvardin 1384'],
            ['FROM @#DJALALI@ FARVA 1384', 'from Farvardin 1384'],
            ['AFT @#DJALALI@ FARVA 1384', 'after Farvardin 1384'],
            ['BEF @#DJALALI@ FARVA 1384', 'before Farvardin 1384'],
            ['@#DJALALI@ 15 ORDIB 1384', '15 Ordibehesht 1384'],
            ['@#DJALALI@ ORDIB 1384', 'Ordibehesht 1384'],
            ['ABT @#DJALALI@ ORDIB 1384', 'about Ordibehesht 1384'],
            ['FROM @#DJALALI@ ORDIB 1384', 'from Ordibehesht 1384'],
            ['AFT @#DJALALI@ ORDIB 1384', 'after Ordibehesht 1384'],
            ['BEF @#DJALALI@ ORDIB 1384', 'before Ordibehesht 1384'],
            ['@#DJALALI@ 15 KHORD 1384', '15 Khordad 1384'],
            ['@#DJALALI@ KHORD 1384', 'Khordad 1384'],
            ['ABT @#DJALALI@ KHORD 1384', 'about Khordad 1384'],
            ['FROM @#DJALALI@ KHORD 1384', 'from Khordad 1384'],
            ['AFT @#DJALALI@ KHORD 1384', 'after Khordad 1384'],
            ['BEF @#DJALALI@ KHORD 1384', 'before Khordad 1384'],
            ['@#DJALALI@ 15 TIR 1384', '15 Tir 1384'],
            ['@#DJALALI@ TIR 1384', 'Tir 1384'],
            ['ABT @#DJALALI@ TIR 1384', 'about Tir 1384'],
            ['FROM @#DJALALI@ TIR 1384', 'from Tir 1384'],
            ['AFT @#DJALALI@ TIR 1384', 'after Tir 1384'],
            ['BEF @#DJALALI@ TIR 1384', 'before Tir 1384'],
            ['@#DJALALI@ 15 MORDA 1384', '15 Mordad 1384'],
            ['@#DJALALI@ MORDA 1384', 'Mordad 1384'],
            ['ABT @#DJALALI@ MORDA 1384', 'about Mordad 1384'],
            ['FROM @#DJALALI@ MORDA 1384', 'from Mordad 1384'],
            ['AFT @#DJALALI@ MORDA 1384', 'after Mordad 1384'],
            ['BEF @#DJALALI@ MORDA 1384', 'before Mordad 1384'],
            ['@#DJALALI@ 15 SHAHR 1384', '15 Shahrivar 1384'],
            ['@#DJALALI@ SHAHR 1384', 'Shahrivar 1384'],
            ['ABT @#DJALALI@ SHAHR 1384', 'about Shahrivar 1384'],
            ['FROM @#DJALALI@ SHAHR 1384', 'from Shahrivar 1384'],
            ['AFT @#DJALALI@ SHAHR 1384', 'after Shahrivar 1384'],
            ['BEF @#DJALALI@ SHAHR 1384', 'before Shahrivar 1384'],
            ['@#DJALALI@ 15 MEHR 1384', '15 Mehr 1384'],
            ['@#DJALALI@ MEHR 1384', 'Mehr 1384'],
            ['ABT @#DJALALI@ MEHR 1384', 'about Mehr 1384'],
            ['FROM @#DJALALI@ MEHR 1384', 'from Mehr 1384'],
            ['AFT @#DJALALI@ MEHR 1384', 'after Mehr 1384'],
            ['BEF @#DJALALI@ MEHR 1384', 'before Mehr 1384'],
            ['@#DJALALI@ 15 ABAN 1384', '15 Aban 1384'],
            ['@#DJALALI@ ABAN 1384', 'Aban 1384'],
            ['ABT @#DJALALI@ ABAN 1384', 'about Aban 1384'],
            ['FROM @#DJALALI@ ABAN 1384', 'from Aban 1384'],
            ['AFT @#DJALALI@ ABAN 1384', 'after Aban 1384'],
            ['BEF @#DJALALI@ ABAN 1384', 'before Aban 1384'],
            ['@#DJALALI@ 15 AZAR 1384', '15 Azar 1384'],
            ['@#DJALALI@ AZAR 1384', 'Azar 1384'],
            ['ABT @#DJALALI@ AZAR 1384', 'about Azar 1384'],
            ['FROM @#DJALALI@ AZAR 1384', 'from Azar 1384'],
            ['AFT @#DJALALI@ AZAR 1384', 'after Azar 1384'],
            ['BEF @#DJALALI@ AZAR 1384', 'before Azar 1384'],
            ['@#DJALALI@ 15 DEY 1384', '15 Dey 1384'],
            ['@#DJALALI@ DEY 1384', 'Dey 1384'],
            ['ABT @#DJALALI@ DEY 1384', 'about Dey 1384'],
            ['FROM @#DJALALI@ DEY 1384', 'from Dey 1384'],
            ['AFT @#DJALALI@ DEY 1384', 'after Dey 1384'],
            ['BEF @#DJALALI@ DEY 1384', 'before Dey 1384'],
            ['@#DJALALI@ 15 BAHMA 1384', '15 Bahman 1384'],
            ['@#DJALALI@ BAHMA 1384', 'Bahman 1384'],
            ['ABT @#DJALALI@ BAHMA 1384', 'about Bahman 1384'],
            ['FROM @#DJALALI@ BAHMA 1384', 'from Bahman 1384'],
            ['AFT @#DJALALI@ BAHMA 1384', 'after Bahman 1384'],
            ['BEF @#DJALALI@ BAHMA 1384', 'before Bahman 1384'],
            ['@#DJALALI@ 15 ESFAN 1384', '15 Esfand 1384'],
            ['@#DJALALI@ ESFAN 1384', 'Esfand 1384'],
            ['ABT @#DJALALI@ ESFAN 1384', 'about Esfand 1384'],
            ['FROM @#DJALALI@ ESFAN 1384', 'from Esfand 1384'],
            ['AFT @#DJALALI@ ESFAN 1384', 'after Esfand 1384'],
            ['BEF @#DJALALI@ ESFAN 1384', 'before Esfand 1384'],
            ['@#DJALALI@ 1384', '1384'],
            ['ABT @#DJALALI@ 15 FARVA 1384', 'about 15 Farvardin 1384'],
            ['CAL @#DJALALI@ 15 FARVA 1384', 'calculated 15 Farvardin 1384'],
            ['EST @#DJALALI@ 15 FARVA 1384', 'estimated 15 Farvardin 1384'],
            ['BEF @#DJALALI@ 15 FARVA 1384', 'before 15 Farvardin 1384'],
            ['AFT @#DJALALI@ 15 FARVA 1384', 'after 15 Farvardin 1384'],
            ['FROM @#DJALALI@ 15 FARVA 1384', 'from 15 Farvardin 1384'],
            ['TO @#DJALALI@ 15 FARVA 1384', 'to 15 Farvardin 1384'],
            ['BET @#DJALALI@ 15 FARVA 1384 AND @#DJALALI@ 15 ORDIB 1384', 'between 15 Farvardin 1384 and 15 Ordibehesht 1384'],
            ['FROM @#DJALALI@ 15 FARVA 1384 TO @#DJALALI@ 15 ORDIB 1384', 'from 15 Farvardin 1384 to 15 Ordibehesht 1384'],
            ['INT @#DJALALI@ 15 FARVA 1384', 'interpreted 15 Farvardin 1384'],
        ];
    }

    public function testFormatList(): void
    {
        $language = static::language();

        self::assertSame('', $language->formatList([]));
        self::assertSame('one', $language->formatList(['one']));
        self::assertSame('one, two', $language->formatList(['one', 'two']));
        self::assertSame('one, two, three', $language->formatList(['one', 'two', 'three']));

        self::assertSame('', $language->formatListAnd([]));
        self::assertSame('one', $language->formatListAnd(['one']));
        self::assertSame('one dan two', $language->formatListAnd(['one', 'two']));
        self::assertSame('one, two dan three', $language->formatListAnd(['one', 'two', 'three']));

        self::assertSame('', $language->formatListOr([]));
        self::assertSame('one', $language->formatListOr(['one']));
        self::assertSame('one atau two', $language->formatListOr(['one', 'two']));
        self::assertSame('one, two atau three', $language->formatListOr(['one', 'two', 'three']));
    }

    public function testRelationships(): void
    {
        self::initFactories();

        // Core family: husband + wife with son (born 2000) and daughter (born 1998)
        $husband = self::male('h', "1 FAMS @fm@\n1 FAMC @fp@");
        $wife = self::female('w', "1 FAMS @fm@\n1 FAMS @fd@\n1 FAMC @fw@");
        $son = self::male('s', "1 FAMC @fm@\n1 FAMS @fson@\n1 BIRT\n2 DATE 1 JAN 2000");
        $daughter = self::female('d', "1 FAMC @fm@\n1 FAMS @fdau@\n1 BIRT\n2 DATE 1 JAN 1998");
        $child = self::unknown('c', "1 FAMC @fm@");
        $exHusband = self::male('ex', "1 FAMS @fd@");
        $adoptedSon = self::male('as', "1 FAMC @fd@\n2 PEDI adopted");
        $fosterDaughter = self::female('fsd', "1 FAMC @fd@\n2 PEDI foster");
        $stepDaughter = self::female('sd', "1 FAMC @fd@");

        // Husband's family
        $fatherOfH = self::male('fh', "1 FAMS @fp@");
        $motherOfH = self::female('mh', "1 FAMS @fp@\n1 FAMC @fgp@");
        $brotherOfH = self::male('bh', "1 FAMS @fbro@\n1 FAMC @fp@");
        $sisterOfH = self::female('sh', "1 FAMS @fsis@\n1 FAMC @fp@");

        // Wife's family
        $fatherOfW = self::male('fw_h', "1 FAMS @fw@");
        $motherOfW = self::female('fw_w', "1 FAMS @fw@");
        $brotherOfW = self::male('bw', "1 FAMC @fw@");
        $sisterOfW = self::female('sw', "1 FAMC @fw@");

        // Children's spouses
        $wifeOfSon = self::female('ws', "1 FAMS @fson@");
        $husbandOfDaughter = self::male('hd', "1 FAMS @fdau@");

        // Nieces/nephews
        $nieceFromBro = self::female('nb', "1 FAMC @fbro@");
        $nephewFromBro = self::male('npb', "1 FAMC @fbro@");
        $nieceFromSis = self::female('ns', "1 FAMC @fsis@");
        $nephewFromSis = self::male('nps', "1 FAMC @fsis@");

        // Cousins
        $cousinM = self::male('cm', "1 FAMC @fbro@");
        $cousinF = self::female('cf', "1 FAMC @fsis@");

        // Great-grandparents
        $paternalGF = self::male('pgf', "1 FAMS @fgp@");
        $paternalGM = self::female('pgm', "1 FAMS @fgp@");
        $greatAunt = self::female('ga', "1 FAMC @fgp@");
        $greatUncle = self::male('gu', "1 FAMC @fgp@");

        // Engaged
        $engaged = self::female('eng', "1 FAMS @fe@");
        $fiance = self::male('fan', "1 FAMS @fe@");

        // Families
        $fm = self::family('fm', "0 @fm@ FAM\n1 MARR Y\n1 HUSB @h@\n1 WIFE @w@\n1 CHIL @s@\n1 CHIL @d@\n1 CHIL @c@");
        $fd = self::family('fd', "0 @fd@ FAM\n1 DIV Y\n1 HUSB @ex@\n1 WIFE @w@\n1 CHIL @as@\n1 CHIL @sd@\n1 CHIL @fsd@");
        $fp = self::family('fp', "0 @fp@ FAM\n1 HUSB @fh@\n1 WIFE @mh@\n1 CHIL @h@\n1 CHIL @bh@\n1 CHIL @sh@");
        $fw = self::family('fw', "0 @fw@ FAM\n1 HUSB @fw_h@\n1 WIFE @fw_w@\n1 CHIL @w@\n1 CHIL @bw@\n1 CHIL @sw@");
        $fson = self::family('fson', "0 @fson@ FAM\n1 MARR Y\n1 HUSB @s@\n1 WIFE @ws@");
        $fdau = self::family('fdau', "0 @fdau@ FAM\n1 MARR Y\n1 HUSB @hd@\n1 WIFE @d@");
        $fbro = self::family('fbro', "0 @fbro@ FAM\n1 HUSB @bh@\n1 CHIL @nb@\n1 CHIL @npb@\n1 CHIL @cm@");
        $fsis = self::family('fsis', "0 @fsis@ FAM\n1 WIFE @sh@\n1 CHIL @ns@\n1 CHIL @nps@\n1 CHIL @cf@");
        $fgp = self::family('fgp', "0 @fgp@ FAM\n1 HUSB @pgf@\n1 WIFE @pgm@\n1 CHIL @mh@\n1 CHIL @ga@\n1 CHIL @gu@");
        $fe = self::family('fe', "0 @fe@ FAM\n1 ENGA Y\n1 HUSB @fan@\n1 WIFE @eng@");

        self::registerStubs(
            [$husband, $wife, $son, $daughter, $child, $exHusband, $adoptedSon, $fosterDaughter, $stepDaughter,
             $fatherOfH, $motherOfH, $brotherOfH, $sisterOfH,
             $fatherOfW, $motherOfW, $brotherOfW, $sisterOfW,
             $wifeOfSon, $husbandOfDaughter,
             $nieceFromBro, $nephewFromBro, $nieceFromSis, $nephewFromSis,
             $cousinM, $cousinF,
             $paternalGF, $paternalGM, $greatAunt, $greatUncle,
             $engaged, $fiance],
            [$fm, $fd, $fp, $fw, $fson, $fdau, $fbro, $fsis, $fgp, $fe]
        );

        // Partners
        self::assertRelationshipNames('isteri', 'suami', [$husband, $fm, $wife]);
        self::assertRelationshipNames('bekas suami', 'bekas isteri', [$wife, $fd, $exHusband]);
        self::assertRelationshipNames('tunang perempuan', 'tunang lelaki', [$fiance, $fe, $engaged]);

        // Parents / Children
        self::assertRelationshipNames('ibu', 'anak lelaki', [$son, $fm, $wife]);
        self::assertRelationshipNames('bapa', 'anak lelaki', [$son, $fm, $husband]);
        self::assertRelationshipNames('ibu', 'anak perempuan', [$daughter, $fm, $wife]);

        // Adopted / Fostered
        self::assertRelationshipNames('ibu angkat', 'anak lelaki angkat', [$adoptedSon, $fd, $wife]);
        self::assertRelationshipNames('ibu asuh', 'anak perempuan asuh', [$fosterDaughter, $fd, $wife]);

        // Siblings — elder/younger (daughter born 1998 is older than son born 2000)
        self::assertRelationshipNames('kakak perempuan', 'adik lelaki', [$son, $fm, $daughter]);
        self::assertRelationshipNames('adik lelaki', 'kakak perempuan', [$daughter, $fm, $son]);

        // Stepfamily
        self::assertRelationshipName('bapa tiri', [$stepDaughter, $fd, $wife, $fm, $husband]);
        self::assertRelationshipName('anak perempuan tiri', [$husband, $fm, $wife, $fd, $stepDaughter]);

        // In-laws — spouse's parents
        self::assertRelationshipName('ibu mertua', [$husband, $fm, $wife, $fw, $motherOfW]);
        self::assertRelationshipName('bapa mertua', [$husband, $fm, $wife, $fw, $fatherOfW]);
        self::assertRelationshipName('ibu mertua', [$wife, $fm, $husband, $fp, $motherOfH]);
        self::assertRelationshipName('bapa mertua', [$wife, $fm, $husband, $fp, $fatherOfH]);

        // In-laws — child's spouse
        self::assertRelationshipName('menantu perempuan', [$husband, $fm, $son, $fson, $wifeOfSon]);
        self::assertRelationshipName('menantu lelaki', [$husband, $fm, $daughter, $fdau, $husbandOfDaughter]);

        // In-laws — spouse's siblings
        self::assertRelationshipName('ipar lelaki', [$husband, $fm, $wife, $fw, $brotherOfW]);
        self::assertRelationshipName('ipar perempuan', [$husband, $fm, $wife, $fw, $sisterOfW]);

        // Grandparents
        self::assertRelationshipName('nenek', [$son, $fm, $husband, $fp, $motherOfH]);
        self::assertRelationshipName('datuk', [$son, $fm, $husband, $fp, $fatherOfH]);
        self::assertRelationshipName('nenek', [$son, $fm, $wife, $fw, $motherOfW]);
        self::assertRelationshipName('datuk', [$son, $fm, $wife, $fw, $fatherOfW]);

        // Grandchildren
        self::assertRelationshipName('cucu lelaki', [$fatherOfH, $fp, $husband, $fm, $son]);
        self::assertRelationshipName('cucu perempuan', [$fatherOfH, $fp, $husband, $fm, $daughter]);

        // Aunts/Uncles
        self::assertRelationshipName('mak saudara', [$son, $fm, $husband, $fp, $sisterOfH]);
        self::assertRelationshipName('pak saudara', [$son, $fm, $husband, $fp, $brotherOfH]);
        self::assertRelationshipName('mak saudara', [$son, $fm, $wife, $fw, $sisterOfW]);
        self::assertRelationshipName('pak saudara', [$son, $fm, $wife, $fw, $brotherOfW]);

        // Nieces/Nephews
        self::assertRelationshipName('anak saudara perempuan', [$husband, $fp, $brotherOfH, $fbro, $nieceFromBro]);
        self::assertRelationshipName('anak saudara lelaki', [$husband, $fp, $brotherOfH, $fbro, $nephewFromBro]);
        self::assertRelationshipName('anak saudara perempuan', [$husband, $fp, $sisterOfH, $fsis, $nieceFromSis]);
        self::assertRelationshipName('anak saudara lelaki', [$husband, $fp, $sisterOfH, $fsis, $nephewFromSis]);

        // Cousins
        self::assertRelationshipName('sepupu lelaki', [$son, $fm, $husband, $fp, $brotherOfH, $fbro, $cousinM]);
        self::assertRelationshipName('sepupu perempuan', [$son, $fm, $husband, $fp, $sisterOfH, $fsis, $cousinF]);

        // Great-grandparents (dynamic)
        self::assertRelationshipName('nenek buyut', [$son, $fm, $husband, $fp, $motherOfH, $fgp, $paternalGM]);
        self::assertRelationshipName('datuk buyut', [$son, $fm, $husband, $fp, $motherOfH, $fgp, $paternalGF]);

        // Great-aunt/uncle (dynamic — grandparent's sibling, n=2)
        self::assertRelationshipName('mak saudara', [$son, $fm, $husband, $fp, $motherOfH, $fgp, $greatAunt]);
        self::assertRelationshipName('pak saudara', [$son, $fm, $husband, $fp, $motherOfH, $fgp, $greatUncle]);
    }
}
