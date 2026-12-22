<?php
namespace RM\CookieConsent\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RM\CookieConsent\Csv;

class CsvTest extends TestCase {

	public function test_row_quotes_and_neutralizes_formulas(): void {
		$this->assertSame( "\"'=1+1\",\"a,b\",\"c\"\"d\"\r\n", Csv::row( array( '=1+1', 'a,b', 'c"d' ) ) );
	}

	public function test_other_formula_prefixes(): void {
		$this->assertSame( "\"'+1\",\"'-2\",\"'@x\",\"ok\",\"3\"\r\n", Csv::row( array( '+1', '-2', '@x', 'ok', 3 ) ) );
	}
}
