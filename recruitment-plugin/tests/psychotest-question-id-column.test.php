<?php

require_once dirname( __DIR__ ) . '/database/connection/class-oracle-connection.php';
require_once dirname( __DIR__ ) . '/database/class-database.php';

$database_class = new ReflectionClass( Recruitment_Database::class );
$resolve_column = $database_class->getMethod( 'resolve_psychotest_question_id_column' );
$replace_column = $database_class->getMethod( 'replace_psychotest_question_id_column' );

if ( 'PEERTANYAAN_PSIKOTES_ID' !== $resolve_column->invoke( null, [ 'PEERTANYAAN_PSIKOTES_ID' ] ) ) {
    throw new RuntimeException( 'Legacy Oracle question primary-key spelling was not recognized.' );
}
if ( 'PERTANYAAN_PSIKOTES_ID' !== $resolve_column->invoke( null, [ 'PERTANYAAN_PSIKOTES_ID' ] ) ) {
    throw new RuntimeException( 'Standard Oracle question primary-key spelling was not recognized.' );
}

foreach ( [ [], [ 'OTHER_ID' ], [ 'PEERTANYAAN_PSIKOTES_ID', 'PERTANYAAN_PSIKOTES_ID' ] ] as $columns ) {
    try {
        $resolve_column->invoke( null, $columns );
    } catch ( ReflectionException $exception ) {
        throw $exception;
    } catch ( RuntimeException $exception ) {
        continue;
    }
    throw new RuntimeException( 'Unsupported or ambiguous question primary-key columns were accepted.' );
}

$sql = 'JOIN HRS_PERTANYAAN_PSIKOTES q ON q.PEERTANYAAN_PSIKOTES_ID = r.PERTANYAAN_PSIKOTES_ID';
$normalized = $replace_column->invoke( null, $sql, 'PERTANYAAN_PSIKOTES_ID' );
if ( 'JOIN HRS_PERTANYAAN_PSIKOTES q ON q.PERTANYAAN_PSIKOTES_ID = r.PERTANYAAN_PSIKOTES_ID' !== $normalized ) {
    throw new RuntimeException( 'Question ID normalization changed the answer-table foreign key.' );
}

echo "Psychotest question ID column compatibility checks passed.\n";
