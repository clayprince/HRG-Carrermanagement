<?php

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );

function absint( $value ): int {
    return abs( (int) $value );
}

require_once dirname( __DIR__ ) . '/includes/class-iq-assessment.php';

$assessment = ( new ReflectionClass( Recruitment_IQ_Assessment::class ) )->newInstanceWithoutConstructor();
$select_question = new ReflectionMethod( Recruitment_IQ_Assessment::class, 'select_random_iq_question' );
if ( PHP_VERSION_ID < 80100 ) {
    $select_question->setAccessible( true );
}

$questions = [
    [ 'id' => 11, 'choices' => [ [ 'id' => 101 ], [ 'id' => 102 ], [ 'id' => 103 ] ] ],
    [ 'id' => 12, 'choices' => [ [ 'id' => 201 ], [ 'id' => 202 ] ] ],
    [ 'id' => 0, 'choices' => [ [ 'id' => 301 ], [ 'id' => 302 ] ] ],
    [ 'id' => 13, 'choices' => [ [ 'id' => 401 ] ] ],
];

for ( $attempt = 0; $attempt < 20; $attempt++ ) {
    $selected = $select_question->invoke( $assessment, $questions );
    if ( ! is_array( $selected )
        || ! in_array( $selected['question_id'], [ 11, 12 ], true )
        || count( $selected['choice_order'] ) < 2 ) {
        throw new RuntimeException( 'IQ session selection must return one valid question with its answer choices.' );
    }

    $selected_question = $questions[ 0 ]['id'] === $selected['question_id'] ? $questions[0] : $questions[1];
    $expected_choice_ids = array_column( $selected_question['choices'], 'id' );
    $actual_choice_ids = $selected['choice_order'];
    sort( $expected_choice_ids );
    sort( $actual_choice_ids );
    if ( $expected_choice_ids !== $actual_choice_ids ) {
        throw new RuntimeException( 'IQ session selection must preserve all choices for the selected question.' );
    }
}

if ( null !== $select_question->invoke( $assessment, [ [ 'id' => 1, 'choices' => [ [ 'id' => 1 ] ] ] ] ) ) {
    throw new RuntimeException( 'IQ selection must reject question banks without a valid question.' );
}

echo "Randomized IQ question checks passed.\n";
