<?php

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );

$catalog_path = dirname( __DIR__ ) . '/database/personality-assessment.json';
$catalog_contents = is_readable( $catalog_path ) ? file_get_contents( $catalog_path ) : false;
$catalog = is_string( $catalog_contents ) ? json_decode( $catalog_contents, true ) : null;
foreach ( [ 'disc' => [ 24, 4 ], 'papi' => [ 90, 2 ] ] as $test_key => [ $question_count, $item_count ] ) {
    $definition = is_array( $catalog ) && is_array( $catalog[ $test_key ] ?? null ) ? $catalog[ $test_key ] : [];
    $questions = $definition['questions'] ?? null;
    if ( ! is_array( $questions ) || $question_count !== count( $questions ) ) {
        throw new RuntimeException( sprintf( 'The built-in %s catalog must contain exactly %d questions.', strtoupper( $test_key ), $question_count ) );
    }

    foreach ( array_values( $questions ) as $index => $question ) {
        $items = is_array( $question ) ? ( $question['items'] ?? null ) : null;
        if ( ! is_array( $question ) || $index + 1 !== ( $question['number'] ?? null )
            || ! is_array( $items ) || $item_count !== count( $items ) ) {
            throw new RuntimeException( sprintf( 'Each %s question must be sequentially numbered and contain %d statements.', strtoupper( $test_key ), $item_count ) );
        }

        foreach ( $items as $item ) {
            if ( ! is_string( $item ) || '' === trim( $item ) ) {
                throw new RuntimeException( sprintf( '%s statements must contain non-empty text.', strtoupper( $test_key ) ) );
            }
        }
    }
}

$disc_questions = $catalog['disc']['questions'];
$disc_groups = array_map(
    static fn ( array $question ): string => json_encode(
        array_map( 'trim', $question['items'] ),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ),
    $disc_questions
);
if ( count( $disc_groups ) !== count( array_unique( $disc_groups ) ) ) {
    throw new RuntimeException( 'Each DISC question group must be unique.' );
}
if ( 'Siap beroposisi' !== $disc_questions[3]['items'][3] ) {
    throw new RuntimeException( 'DISC question 4 must match the supplied source PDF.' );
}

require_once dirname( __DIR__ ) . '/services/class-psychotest-scoring-service.php';
require_once dirname( __DIR__ ) . '/services/class-assessment-report-generator.php';
require_once dirname( __DIR__ ) . '/vendor/autoload.php';

$chart_method = new ReflectionMethod( Recruitment_Assessment_Report_Generator::class, 'render_papi_wheel_svg' );
if ( PHP_VERSION_ID < 80100 ) {
    $chart_method->setAccessible( true );
}
$report = ( new ReflectionClass( Recruitment_Assessment_Report_Generator::class ) )->newInstanceWithoutConstructor();
$chart_html = $chart_method->invoke( $report, array_fill_keys( Recruitment_Psychotest_Scoring_Service::PAPI_DIMENSIONS, 5 ) );
if ( ! preg_match( '/data:image\/svg\+xml;base64,([A-Za-z0-9+\/=]+)/', $chart_html, $chart_match ) ) {
    throw new RuntimeException( 'The PAPI radar chart must be embedded as an SVG image for PDF rendering.' );
}
$chart_svg = base64_decode( $chart_match[1], true );
if ( false === $chart_svg
    || 20 !== substr_count( $chart_svg, '<line ' )
    || 1 !== substr_count( $chart_svg, '<polygon ' ) ) {
    throw new RuntimeException( 'The PAPI radar chart must display all 20 dimensions as a polygon chart.' );
}

$dompdf = new \Dompdf\Dompdf();
$dompdf->loadHtml( '<!doctype html><html><body>' . $chart_html . '</body></html>', 'UTF-8' );
$dompdf->setPaper( 'A4', 'portrait' );
$dompdf->render();
if ( 0 !== strpos( $dompdf->output(), '%PDF-' ) ) {
    throw new RuntimeException( 'Dompdf did not render the PAPI radar chart into a PDF.' );
}

$disc_chart_method = new ReflectionMethod( Recruitment_Assessment_Report_Generator::class, 'render_disc_svg' );
if ( PHP_VERSION_ID < 80100 ) {
    $disc_chart_method->setAccessible( true );
}
$disc_chart = $disc_chart_method->invoke( $report, 'MOST', [ 'D' => 3, 'I' => 2, 'S' => 1, 'C' => 0 ], '#dc2626' );
if ( false === strpos( $disc_chart, '<svg ' )
    || false === strpos( $disc_chart, '>MOST</text>' )
    || false === strpos( $disc_chart, 'width="165" height="175"' ) ) {
    throw new RuntimeException( 'The WPA profile charts must render within the three-column report layout.' );
}

echo "DISC and PAPI catalog checks passed.\n";
