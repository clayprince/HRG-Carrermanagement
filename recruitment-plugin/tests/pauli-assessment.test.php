<?php

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );

function absint( $value ): int {
    return abs( (int) $value );
}

require_once dirname( __DIR__ ) . '/services/class-psychotest-scoring-service.php';
require_once dirname( __DIR__ ) . '/services/class-assessment-report-generator.php';
require_once dirname( __DIR__ ) . '/database/class-database.php';
require_once dirname( __DIR__ ) . '/includes/class-pauli-assessment.php';

class Recruitment_Pauli_Test_Database extends Recruitment_Database {
    public function save_pauli_column_response( int $candidate_id, int $test_id, int $question_id, int $response_id, string $answers, array $numbers, int $answer_width = 1, int $period_seconds = 0 ): array {
        return [ 'success' => true, 'response_id' => $response_id > 0 ? $response_id : 1 ];
    }
}

$sample_totals = [ 92, 90, 76, 81, 92, 89, 80, 92, 84, 87, 93, 95, 90, 93, 85, 85, 90, 94, 100, 104 ];
$columns = [];
foreach ( $sample_totals as $index => $total ) {
    $columns[] = [
        'column' => $index + 1,
        'period_seconds' => 180,
        'total_answered' => $total,
        'total_correct' => $total,
        'total_wrong' => 0,
        'corrections_known' => true,
        'corrected_count' => 0,
    ];
}

$evaluation = ( new Recruitment_Psychotest_Scoring_Service() )->evaluate_pauli( $columns );
$expected_matrix = [
    [ null, 8, 18, 42, 11, 19, 30, 0, 8, 24, 37, 44, 49, 9, 16, 31, 46, 6, 12, 12 ],
    [ 50, 50, 50, 0, 50, 50, 50, 50, 50, 50, 50, 50, 0, 50, 50, 50, 0, 50, 50, 50 ],
    [ 42, 32, 8, 39, 31, 20, 0, 42, 26, 13, 6, 1, 41, 34, 19, 4, 44, 38, 38, 42 ],
    $sample_totals,
];
$actual_matrix = array_map(
    static fn ( array $row ): array => $row['values'],
    $evaluation['pauli_matrix']
);

if ( 1792 !== $evaluation['jumlah']
    || 89.6 !== $evaluation['rata_rata']
    || 28 !== $evaluation['tinggi']
    || 20 !== $evaluation['tempat_puncak']['column']
    || $expected_matrix !== $actual_matrix ) {
    throw new RuntimeException( 'Pauli scoring did not match the workbook matrix and summary.' );
}
$expected_row_labels = [
    '1',
    '2',
    '3',
    'Total',
];
if ( $expected_row_labels !== array_column( $evaluation['pauli_matrix'], 'label' ) ) {
    throw new RuntimeException( 'Pauli report rows must use the reference Kurun 1–3 and Total labels.' );
}

$carry_columns = [];
foreach ( [ 50, 48, 50, 0, 19 ] as $index => $total ) {
    $carry_columns[] = [
        'column' => $index + 1,
        'period_seconds' => 180,
        'total_answered' => $total,
        'total_correct' => $total,
        'total_wrong' => 0,
        'corrections_known' => true,
        'corrected_count' => 0,
    ];
}
$carry_evaluation = ( new Recruitment_Psychotest_Scoring_Service() )->evaluate_pauli( $carry_columns );
$carry_matrix = array_map(
    static fn ( array $row ): array => $row['values'],
    $carry_evaluation['pauli_matrix']
);
if ( [
    [ null, 0, 2, 0, 2 ],
    [ 50, 0, 0, 0, 0 ],
    [ 0, 48, 48, 0, 17 ],
    [ 50, 48, 50, 0, 19 ],
] !== $carry_matrix ) {
    throw new RuntimeException( 'Pauli matrix must carry pending pairs forward and stack complete groups of 50.' );
}

$empty_columns = [];
foreach ( $columns as $column ) {
    $empty_columns[] = array_merge(
        $column,
        [
            'total_answered' => 0,
            'total_correct' => 0,
            'total_wrong' => 0,
        ]
    );
}
$empty_evaluation = ( new Recruitment_Psychotest_Scoring_Service() )->evaluate_pauli( $empty_columns );
if ( true === $empty_evaluation['has_data'] || 0 !== $empty_evaluation['jumlah'] ) {
    throw new RuntimeException( 'Pauli columns with no answers must not be reported as a completed result.' );
}

$expected_simpangan = 125 / $evaluation['jumlah'] * $evaluation['total_simpangan'];
if ( abs( $expected_simpangan - $evaluation['simpangan'] ) > 0.0000001 ) {
    throw new RuntimeException( 'Pauli Simpangan normalization is incorrect.' );
}

$chart_method = new ReflectionMethod( Recruitment_Assessment_Report_Generator::class, 'render_pauli_svg' );
if ( PHP_VERSION_ID < 80100 ) {
    $chart_method->setAccessible( true );
}
$chart_html = $chart_method->invoke(
    new Recruitment_Assessment_Report_Generator(),
    $evaluation['column_totals'],
    $evaluation['trend_values']
);
if ( ! preg_match( '/data:image\/svg\+xml;base64,([A-Za-z0-9+\/=]+)/', $chart_html, $chart_match ) ) {
    throw new RuntimeException( 'Pauli chart must be embedded as an SVG image for PDF rendering.' );
}
$chart_svg = base64_decode( $chart_match[1], true );
if ( false === $chart_svg
    || false === strpos( $chart_svg, 'fill="#c0ffff"' )
    || false === strpos( $chart_svg, 'stroke="#0000cc"' )
    || false === strpos( $chart_svg, 'stroke="#ff0000"' )
    || false === strpos( $chart_svg, '>70</text>' )
    || false === strpos( $chart_svg, '>110</text>' )
    || false === strpos( $chart_svg, '>20</text>' ) ) {
    throw new RuntimeException( 'Pauli chart is missing its workbook-style plot, series, or period labels.' );
}
if ( false !== strpos( $chart_svg, 'clip-path=' ) ) {
    throw new RuntimeException( 'Pauli chart must keep series within the plot without unsupported clipping.' );
}
preg_match_all( '/<polyline[^>]*points="([^"]+)"/', $chart_svg, $chart_polylines );
foreach ( $chart_polylines[1] as $polyline ) {
    foreach ( explode( ' ', $polyline ) as $point ) {
        $coordinates = explode( ',', $point );
        if ( count( $coordinates ) !== 2 || (float) $coordinates[1] < 24 || (float) $coordinates[1] > 270 ) {
            throw new RuntimeException( 'Pauli chart series escaped the plot bounds.' );
        }
    }
}

$low_columns = [];
foreach ( [ 15, 8, 0, 0, 8, 17, 18, 13, 14, 14 ] as $index => $total ) {
    $low_columns[] = [
        'column' => $index + 1,
        'period_seconds' => 180,
        'total_answered' => $total,
        'total_correct' => $total,
        'total_wrong' => 0,
        'corrections_known' => true,
        'corrected_count' => 0,
    ];
}
$low_evaluation = ( new Recruitment_Psychotest_Scoring_Service() )->evaluate_pauli( $low_columns );
$low_chart_html = $chart_method->invoke(
    new Recruitment_Assessment_Report_Generator(),
    $low_evaluation['column_totals'],
    $low_evaluation['trend_values']
);
if ( ! preg_match( '/data:image\/svg\+xml;base64,([A-Za-z0-9+\/=]+)/', $low_chart_html, $low_chart_match ) ) {
    throw new RuntimeException( 'Low Pauli chart must be embedded as an SVG image.' );
}
$low_chart_svg = base64_decode( $low_chart_match[1] ?? '', true );
if ( false === $low_chart_svg
    || false === strpos( $low_chart_svg, '>0</text>' )
    || false === strpos( $low_chart_svg, '>20</text>' ) ) {
    throw new RuntimeException( 'Low Pauli results must use a readable data-driven Y-axis.' );
}
preg_match_all( '/<polyline[^>]*points="([^"]+)"/', $low_chart_svg, $low_chart_polylines );
foreach ( $low_chart_polylines[1] as $polyline ) {
    foreach ( explode( ' ', $polyline ) as $point ) {
        $coordinates = explode( ',', $point );
        if ( count( $coordinates ) !== 2 || (float) $coordinates[1] < 24 || (float) $coordinates[1] > 270 ) {
            throw new RuntimeException( 'Low Pauli results caused the chart series to overflow.' );
        }
    }
}

$workbook_totals = [ 170, 134, 137, 133, 147, 149, 156, 148, 158, 169, 154, 152, 164, 160, 153, 144, 153, 150, 147, 139 ];
$workbook_columns = [];
foreach ( $workbook_totals as $index => $total ) {
    $workbook_columns[] = [
        'column' => $index + 1,
        'period_seconds' => 180,
        'total_answered' => $total,
        'total_correct' => $total,
        'total_wrong' => 0,
        'corrections_known' => true,
        'corrected_count' => 0 === $index ? 7 : 0,
        'worked' => $total,
    ];
}
$workbook_evaluation = ( new Recruitment_Psychotest_Scoring_Service() )->evaluate_pauli( $workbook_columns );
if ( 3017 !== $workbook_evaluation['jumlah']
    || 150.85 !== $workbook_evaluation['rata_rata']
    || 37 !== $workbook_evaluation['tinggi']
    || 1 !== $workbook_evaluation['tempat_puncak']['column']
    || 7 !== $workbook_evaluation['dibetulkan_count']
    || 1.75 !== $workbook_evaluation['dibetulkan_pct']
    || 80.6875 !== $workbook_evaluation['total_simpangan']
    || abs( 3.3430353 - $workbook_evaluation['simpangan'] ) > 0.0000001
    || 16 !== count( $workbook_evaluation['period_deviations'] ) ) {
    throw new RuntimeException( 'Pauli summary and deviations must match the documented 20-period example.' );
}
$expected_period_deviations = [
    7.3125, 12.9375, 0.5625, 0.1875, 4.96875, 5.09375, 2.84375, 11.78125,
    3.875, 5.125, 7.625, 4.375, 1.25, 8.25, 2.75, 1.75,
];
$actual_period_deviations = array_column( $workbook_evaluation['period_deviations'], 'value' );
if ( $expected_period_deviations !== $actual_period_deviations ) {
    throw new RuntimeException( 'Per-period Pauli deviations must match the source workbook.' );
}
$workbook_matrix = array_map(
    static fn ( array $row ): array => $row['values'],
    $workbook_evaluation['pauli_matrix']
);
if ( [
    [ null, 30, 46, 9, 26, 29, 30, 24, 26, 18, 49, 45, 43, 29, 19, 16, 22, 19, 19, 22 ],
    [ 150, 100, 50, 100, 100, 100, 100, 100, 100, 150, 100, 100, 100, 100, 100, 100, 100, 100, 100, 100 ],
    [ 20, 4, 41, 24, 21, 20, 26, 24, 32, 1, 5, 7, 21, 31, 34, 28, 31, 31, 28, 17 ],
    $workbook_totals,
] !== $workbook_matrix ) {
    throw new RuntimeException( 'Pauli 50-pair carryover rows must match the documented period totals.' );
}
$workbook_trend = [];
foreach ( $workbook_totals as $index => $total ) {
    $workbook_trend[] = [
        'column' => $index + 1,
        'value' => $total,
    ];
}
$workbook_chart_html = $chart_method->invoke(
    new Recruitment_Assessment_Report_Generator(),
    $workbook_columns,
    $workbook_trend
);
preg_match( '/data:image\/svg\+xml;base64,([A-Za-z0-9+\/=]+)/', $workbook_chart_html, $workbook_chart_match );
$workbook_chart_svg = base64_decode( $workbook_chart_match[1] ?? '', true );
if ( false === $workbook_chart_svg
    || false === strpos( $workbook_chart_svg, '>100</text>' )
    || false === strpos( $workbook_chart_svg, '>200</text>' ) ) {
    throw new RuntimeException( 'Workbook-range Pauli results must preserve the reference Y-axis.' );
}

$correction_method = new ReflectionMethod( Recruitment_Database::class, 'build_pauli_correction_metadata' );
if ( PHP_VERSION_ID < 80100 ) {
    $correction_method->setAccessible( true );
}
$correction_numbers = [ 1, 2, 2, 3, 4 ];
$initial_answers = '0000';
$initial_state = $correction_method->invoke( null, null, $initial_answers, $correction_numbers, 1, 4 );
if (
    true !== $initial_state['corrections_known']
    || 2 !== $initial_state['correction_version']
    || 0 !== $initial_state['correction_count']
) {
    throw new RuntimeException( 'New Pauli responses must start with known zero corrections.' );
}

$stored_response = [
    'numbers' => $correction_numbers,
    'answers' => $initial_answers,
    'correction_version' => 2,
    'corrections_known' => true,
    'correction_mask' => base64_encode( str_repeat( chr( 0 ), 1 ) ),
    'correction_count' => 0,
];
$updated_answers = '3400';
$updated_state = $correction_method->invoke( null, json_encode( $stored_response ), $updated_answers, $correction_numbers, 1, 4 );
if ( true !== $updated_state['corrections_known'] || 2 !== $updated_state['correction_count'] ) {
    throw new RuntimeException( 'Only wrong-to-correct Pauli answer changes must count as corrections.' );
}

$stored_response = array_merge( $stored_response, $updated_state, [ 'answers' => $updated_answers ] );
$repeated_state = $correction_method->invoke( null, json_encode( $stored_response ), $updated_answers, $correction_numbers, 1, 4 );
if ( 2 !== $repeated_state['correction_count'] ) {
    throw new RuntimeException( 'Repeated saves must not double-count corrected answers.' );
}

$changed_back_to_wrong = '1400';
$wrong_again_state = $correction_method->invoke(
    null,
    json_encode( $stored_response ),
    $changed_back_to_wrong,
    $correction_numbers,
    1,
    4
);
if ( 2 !== $wrong_again_state['correction_count'] ) {
    throw new RuntimeException( 'Changing a corrected answer back to wrong must not erase or double-count its correction.' );
}

$extended_numbers = [ 1, 2, 2, 3, 4, 5, 6 ];
$extended_answers = '340000';
$extended_state = $correction_method->invoke(
    null,
    json_encode( $stored_response ),
    $extended_answers,
    $extended_numbers,
    1,
    6
);
if ( true !== $extended_state['corrections_known'] || 2 !== $extended_state['correction_count'] ) {
    throw new RuntimeException( 'Extending a Pauli response must preserve its correction metadata.' );
}

$legacy_state = $correction_method->invoke(
    null,
    json_encode( [ 'answers' => $initial_answers, 'numbers' => $correction_numbers ] ),
    $updated_answers,
    $correction_numbers,
    1,
    4
);
if ( true === $legacy_state['corrections_known'] ) {
    throw new RuntimeException( 'Legacy Pauli correction history must remain unavailable.' );
}

$database_answer_validator = new ReflectionMethod( Recruitment_Database::class, 'matches_pauli_answers' );
$legacy_answer_metrics = new ReflectionMethod( Recruitment_Database::class, 'calculate_legacy_pauli_response_metrics' );
$assessment_answer_validator = new ReflectionMethod( Recruitment_Pauli_Assessment::class, 'is_valid_answers' );
$sequential_answer_validator = new ReflectionMethod( Recruitment_Pauli_Assessment::class, 'answers_are_sequential' );
$legacy_answer_expander = new ReflectionMethod( Recruitment_Pauli_Assessment::class, 'expand_legacy_answers' );
$number_sequence_generator = new ReflectionMethod( Recruitment_Pauli_Assessment::class, 'generate_number_sequence' );
$sequence_randomization_inference = new ReflectionMethod( Recruitment_Pauli_Assessment::class, 'infer_sequence_randomization' );
$column_extension = new ReflectionMethod( Recruitment_Pauli_Assessment::class, 'extend_column' );
$advance_grid_period = new ReflectionMethod( Recruitment_Pauli_Assessment::class, 'advance_grid_period' );
$target_segment = new ReflectionMethod( Recruitment_Pauli_Assessment::class, 'get_target_segment' );
$segment_deadline = new ReflectionMethod( Recruitment_Pauli_Assessment::class, 'get_segment_deadline' );
if ( PHP_VERSION_ID < 80100 ) {
    $database_answer_validator->setAccessible( true );
    $legacy_answer_metrics->setAccessible( true );
    $assessment_answer_validator->setAccessible( true );
    $sequential_answer_validator->setAccessible( true );
    $legacy_answer_expander->setAccessible( true );
    $number_sequence_generator->setAccessible( true );
    $sequence_randomization_inference->setAccessible( true );
    $column_extension->setAccessible( true );
    $advance_grid_period->setAccessible( true );
    $target_segment->setAccessible( true );
    $segment_deadline->setAccessible( true );
}
$assessment = ( new ReflectionClass( Recruitment_Pauli_Assessment::class ) )->newInstanceWithoutConstructor();
$database = ( new ReflectionClass( Recruitment_Database::class ) )->newInstanceWithoutConstructor();
$legacy_metrics = $legacy_answer_metrics->invoke( null, '002008', [ 5, 7, 1 ], 0 );
if ( 2 !== $legacy_metrics['total_answered']
    || 2 !== $legacy_metrics['total_correct']
    || 0 !== $legacy_metrics['total_wrong'] ) {
    throw new RuntimeException( 'Legacy Pauli reports must count each three-character answer as one number pair.' );
}
$legacy_wrong_metrics = $legacy_answer_metrics->invoke( null, '012001', [ 5, 7, 1 ], 0 );
if ( 2 !== $legacy_wrong_metrics['total_answered']
    || 1 !== $legacy_wrong_metrics['total_correct']
    || 1 !== $legacy_wrong_metrics['total_wrong'] ) {
    throw new RuntimeException( 'Legacy Pauli reports must score whole-pair answers, not individual answer digits.' );
}
$fifty_pair_numbers = $number_sequence_generator->invoke( $assessment, 50, false, 0 );
if ( 51 !== count( $fifty_pair_numbers ) || 50 !== count( $fifty_pair_numbers ) - 1 ) {
    throw new RuntimeException( 'A 50-pair Pauli batch must contain 51 numbers and 50 adjacent pairs.' );
}
if ( $sequence_randomization_inference->invoke( $assessment, [ [ 'numbers' => $fifty_pair_numbers ] ], 50 )
    || ! $sequence_randomization_inference->invoke( $assessment, [ [ 'numbers' => array_fill( 0, 51, 9 ) ] ], 50 ) ) {
    throw new RuntimeException( 'Legacy Pauli sessions must preserve their original sequence randomization mode.' );
}
$timed_session = [
    'version' => 6,
    'started_at' => 1000,
    'deadline' => 1900,
    'duration_minutes' => 15,
    'columns' => array_fill( 0, 5, [] ),
];
if ( 0 !== $target_segment->invoke( $assessment, $timed_session, 1179 )
    || 1 !== $target_segment->invoke( $assessment, $timed_session, 1180 )
    || 5 !== $target_segment->invoke( $assessment, $timed_session, 1900 )
    || 1180 !== $segment_deadline->invoke( $assessment, $timed_session, 0 )
    || 1900 !== $segment_deadline->invoke( $assessment, $timed_session, 4 ) ) {
    throw new RuntimeException( 'Pauli recap periods must remain three minutes while the total HR deadline is preserved.' );
}
$extension_state = [
    'answer_width' => 3,
    'initial_pairs' => 50,
    'randomize' => false,
    'columns' => [
        [
            'numbers' => $fifty_pair_numbers,
            'answers' => '012' . str_repeat( '---', 49 ),
            'answer_width' => 3,
        ],
    ],
];
for ( $batch = 1; $batch <= 23; $batch++ ) {
    $extension_arguments = [ &$extension_state, 0 ];
    $extension_result = $column_extension->invokeArgs( $assessment, $extension_arguments );
    $expected_pairs = 50 + ( $batch * 50 );
    if ( empty( $extension_result['success'] )
        || $expected_pairs !== $extension_result['answer_count']
        || $expected_pairs + 1 !== count( $extension_state['columns'][0]['numbers'] )
        || $expected_pairs * 3 !== strlen( $extension_state['columns'][0]['answers'] ) ) {
        throw new RuntimeException( 'Pauli periods must grow in batches without a fixed pair ceiling.' );
    }
}
if ( '012' !== substr( $extension_state['columns'][0]['answers'], 0, 3 )
    || ! $assessment_answer_validator->invoke( $assessment, $extension_state['columns'][0]['answers'], 3, 1200 ) ) {
    throw new RuntimeException( 'Extending a Pauli period must preserve prior answers and allow more than 50 pairs.' );
}
$grid_extension_state = [
    'answer_width' => 3,
    'initial_pairs' => 2000,
    'randomize' => false,
    'columns' => [
        [
            'numbers' => $number_sequence_generator->invoke( $assessment, 2000, false, 0 ),
            'answers' => '003' . str_repeat( '---', 1999 ),
            'answer_width' => 3,
        ],
    ],
];
$grid_extension_arguments = [ &$grid_extension_state, 0 ];
$grid_extension = $column_extension->invokeArgs( $assessment, $grid_extension_arguments );
if (
    empty( $grid_extension['success'] )
    || 4000 !== $grid_extension['answer_count']
    || 4001 !== count( $grid_extension_state['columns'][0]['numbers'] )
    || 12000 !== strlen( $grid_extension_state['columns'][0]['answers'] )
    || '003' !== substr( $grid_extension_state['columns'][0]['answers'], 0, 3 )
) {
    throw new RuntimeException( 'The Pauli grid must append another 20-column batch without changing earlier answers.' );
}
if (
    ! $sequential_answer_validator->invoke( $assessment, '001002---', 3 )
    || $sequential_answer_validator->invoke( $assessment, '---001', 3 )
) {
    throw new RuntimeException( 'Grid answers must be contiguous and cannot skip an unanswered cell.' );
}
$database_property = new ReflectionProperty( Recruitment_Pauli_Assessment::class, 'database' );
if ( PHP_VERSION_ID < 80100 ) {
    $database_property->setAccessible( true );
}
$database_property->setValue( $assessment, ( new ReflectionClass( Recruitment_Pauli_Test_Database::class ) )->newInstanceWithoutConstructor() );
$grid_period_state = [
    'version' => 7,
    'interface' => 'grid',
    'candidate_id' => 1,
    'test_id' => 1,
    'answer_width' => 3,
    'initial_pairs' => 2000,
    'randomize' => false,
    'columns' => [
        [
            'question_id' => 1,
            'numbers' => [ 1, 2, 3, 4, 5 ],
            'answers' => '003' . str_repeat( '---', 3 ),
            'answer_width' => 3,
            'response_id' => 0,
        ],
        [
            'question_id' => 2,
            'numbers' => [],
            'answers' => '',
            'answer_width' => 3,
            'response_id' => 0,
        ],
    ],
];
$grid_period_arguments = [ &$grid_period_state, 0, $grid_period_state['columns'][0]['answers'] ];
$advance_grid_period->invokeArgs( $assessment, $grid_period_arguments );
if (
    [ 1, 2 ] !== $grid_period_state['columns'][0]['numbers']
    || '003' !== $grid_period_state['columns'][0]['answers']
    || [ 2, 3, 4, 5 ] !== $grid_period_state['columns'][1]['numbers']
    || str_repeat( '---', 3 ) !== $grid_period_state['columns'][1]['answers']
) {
    throw new RuntimeException( 'Unanswered grid cells must carry into the next timed period without skipping the next question.' );
}
$lob_converter = new ReflectionMethod( Recruitment_Database::class, 'oracle_lob_to_string' );
if ( PHP_VERSION_ID < 80100 ) {
    $lob_converter->setAccessible( true );
}
$lob_stream = fopen( 'php://temp', 'r+' );
fwrite( $lob_stream, '{"saved":true}' );
rewind( $lob_stream );
$lob_content = $lob_converter->invoke( $database, $lob_stream );
if ( '{"saved":true}' !== $lob_content || is_resource( $lob_stream ) ) {
    throw new RuntimeException( 'Reading a Pauli response LOB must release it before the Oracle transaction commits.' );
}

foreach ( [ 19, 49, 59, 900, 1200 ] as $answer_count ) {
    $empty_answers = str_repeat( '---', $answer_count );
    if (
        ! $database_answer_validator->invoke( null, $empty_answers, 3, $answer_count )
        || ! $assessment_answer_validator->invoke( $assessment, $empty_answers, 3, $answer_count )
        || $assessment_answer_validator->invoke( $assessment, $empty_answers . '---', 3, $answer_count )
    ) {
        throw new RuntimeException( 'Pauli persistence must accept configured answer counts and preserve legacy 900-answer sessions.' );
    }
}
$expanded_legacy_answers = $legacy_answer_expander->invoke( null, str_repeat( '7', 49 ), 49 );
if ( 147 !== strlen( $expanded_legacy_answers ) || '007007' !== substr( $expanded_legacy_answers, 0, 6 ) ) {
    throw new RuntimeException( 'Legacy Pauli answers must be upgraded using the session column length.' );
}

echo "Pauli assessment checks passed.\n";
