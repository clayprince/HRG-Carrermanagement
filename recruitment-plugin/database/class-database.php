<?php

require_once __DIR__ . '/connection/class-oracle-connection.php';

/**
 * Oracle data gateway for the recruitment domain.
 *
 * Pages use this gateway; Oracle configuration and PDO creation are handled
 * by Recruitment_Oracle_Connection.
 */
class Recruitment_Database {

    private const MAX_PSYCHOTEST_IMPORT_QUESTIONS = 200;
    public const WORDPRESS_VACANCY_ID_OFFSET = 1000000000000;
    private ?bool $user_interview_round_history_table_exists = null;
    public const INTERVIEW_ASPECTS = [
        'appearance' => 'Penampilan / Sikap',
        'education_knowledge' => 'Pengetahuan Bidang Pendidikan',
        'motivation' => 'Motivasi',
        'drive_ambition' => 'Drive / Ambisi',
        'initiative_creativity' => 'Inisiatif / Kreativitas',
        'communication' => 'Komunikasi',
        'systematic_analytical_thinking' => 'Konsep Berpikir (Sistematik & Analitis)',
        'leadership' => 'Kepemimpinan',
    ];
    public const INTERVIEW_RATING_OPTIONS = [ 'Baik', 'Cukup', 'Kurang' ];
    public const USER_INTERVIEW_COMPLETED_STATUS = 'Selesai Wawancara User';
    public const ONLINE_PSYCHOTESTS = [
        'iq' => 'IQ / TIKI',
        'pauli' => 'Pauli',
        'disc' => 'DISC',
        'papi' => 'PAPI Kostick',
    ];
    public const OFFLINE_PSYCHOTESTS = [
        'epps' => 'EPPS (di luar sistem)',
        'eas' => 'EAS (di luar sistem)',
        'pf16' => '16 PF (di luar sistem)',
        'grafis_tap5' => 'Grafis / TAP 5 (di luar sistem)',
        'pauli_kreplin' => 'Pauli / Kreplin (di luar sistem)',
        'ist' => 'IST (di luar sistem)',
        'tba' => 'TBA (di luar sistem)',
        'tiki_manual' => 'TIKI (manual)',
        'na4' => 'NA 4 (di luar sistem)',
        'tmc_c4' => 'TMC / C4 (di luar sistem)',
        'instruction_test' => 'Tes Instruksi (di luar sistem)',
        'interest_test' => 'Tes Minat (di luar sistem)',
        'skills_test' => 'Tes Keahlian (di luar sistem)',
    ];

    private Recruitment_Oracle_Connection $oracle;
    private ?string $last_error = null;
    private ?bool $application_token_column_exists = null;
    private ?bool $user_interview_application_link_exists = null;
    private ?bool $interview_evaluation_columns_exist = null;
    private ?bool $hr_user_interview_route_columns_exist = null;
    private ?bool $user_interview_actor_column_exists = null;
    private ?bool $hr_interview_draft_table_exists = null;
    private ?bool $interview_schedule_table_exists = null;
    private ?bool $interview_booking_table_exists = null;
    private ?bool $interview_schedule_interviewer_column_exists = null;
    private ?bool $psychotest_candidate_score_columns_exist = null;
    private ?string $psychotest_question_id_column = null;
    private ?array $proctoring_report_columns = null;
    private ?string $detail_vacancy_department_id_column = null;
    private ?string $detail_vacancy_department_name_column = null;
    private ?string $landing_department_id_column = null;
    private ?string $landing_department_name_column = null;

    /**
     * @param array<string, string> $config Optional configuration overrides.
     */
    public function __construct( array $config = [] ) {
        $this->oracle = new Recruitment_Oracle_Connection( $config );
    }

    /**
     * Normalize the shared HR/User interview scale and legacy numeric columns.
     *
     * @param array<string, mixed> $ratings
     * @return array{ratings: array<string, string>, rating: string, total_score: int, json: string}|null
     */
    public static function normalize_interview_aspect_ratings( array $ratings ): ?array {
        if ( count( $ratings ) !== count( self::INTERVIEW_ASPECTS ) ) {
            return null;
        }

        $rating_values = [];
        $rating_score_sum = 0;
        $rating_to_score = [ 'Kurang' => 1, 'Cukup' => 2, 'Baik' => 3 ];
        foreach ( self::INTERVIEW_ASPECTS as $key => $label ) {
            unset( $label );
            $value = $ratings[ $key ] ?? null;
            if ( ! is_string( $value ) || ! in_array( $value, self::INTERVIEW_RATING_OPTIONS, true ) ) {
                return null;
            }
            $rating_values[ $key ] = $value;
            $rating_score_sum += $rating_to_score[ $value ];
        }
        if ( array_diff( array_keys( $ratings ), array_keys( self::INTERVIEW_ASPECTS ) ) ) {
            return null;
        }

        $rating_count = count( $rating_values );
        $average = $rating_score_sum / $rating_count;
        $overall_rating = 1.5 > $average ? 'Kurang' : ( 2.5 > $average ? 'Cukup' : 'Baik' );
        $total_score = (int) floor( ( $rating_score_sum - $rating_count ) / ( $rating_count * 2 ) * 100 );
        $json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $rating_values ) : json_encode( $rating_values );
        if ( ! is_string( $json ) ) {
            return null;
        }

        return [
            'ratings' => $rating_values,
            'rating' => $overall_rating,
            'total_score' => $total_score,
            'json' => $json,
        ];
    }

    public static function get_hr_recommendation_for_result( string $result ): ?string {
        switch ( strtoupper( trim( $result ) ) ) {
            case 'LOLOS':
                return 'Lanjut ke Tahap Berikutnya';
            case 'TIDAK_LOLOS':
                return 'Tidak Dilanjutkan';
            default:
                return null;
        }
    }

    /**
     * @return array{mode: string, oracle_role: string}|null
     */
    public static function get_user_interview_route_for_actor_role( string $actor_role ): ?array {
        return [
            'ADMIN_HR' => [ 'mode' => 'HR', 'oracle_role' => 'ADMIN_HR' ],
            'USER_DEPARTMENT' => [ 'mode' => 'DEPARTMENT', 'oracle_role' => 'KEPALA_DEPARTEMEN' ],
        ][ strtoupper( trim( $actor_role ) ) ] ?? null;
    }

    /**
     * @param array<string, mixed> $checklist
     * @return array{statuses: array<string, string>, json: string}|null
     */
    public static function normalize_psychotest_checklist( array $checklist ): ?array {
        $allowed_keys = array_merge( array_keys( self::ONLINE_PSYCHOTESTS ), array_keys( self::OFFLINE_PSYCHOTESTS ) );
        if ( count( $checklist ) !== count( $allowed_keys ) || array_diff( array_keys( $checklist ), $allowed_keys ) ) {
            return null;
        }

        $statuses = [];
        foreach ( $allowed_keys as $key ) {
            $status = $checklist[ $key ] ?? null;
            if ( ! in_array( $status, [ 'completed', 'not_completed' ], true ) ) {
                return null;
            }
            $statuses[ $key ] = $status;
        }
        $json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $statuses ) : json_encode( $statuses );
        if ( ! is_string( $json ) ) {
            return null;
        }

        return [ 'statuses' => $statuses, 'json' => $json ];
    }

    /**
     * Create an Oracle-backed applicant login.
     *
     * @return array{success: bool, account?: array{id: string, profile_id: string, email: string, full_name: string}, error?: string}
     */
    public function create_applicant_account( string $email, string $full_name, string $password, array $profile_data ): array {
        $email = strtolower( trim( $email ) );
        $full_name = trim( $full_name );
        if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) || 50 < strlen( $email ) || '' === $full_name || 255 < strlen( $full_name ) || strlen( $password ) < 10 ) {
            return [ 'success' => false, 'error' => 'invalid_account_data' ];
        }
        $profile_details = $profile_data['profile_details'] ?? null;
        if ( ! is_array( $profile_details ) || $email !== strtolower( trim( (string) ( $profile_data['email'] ?? '' ) ) ) || $full_name !== trim( (string) ( $profile_data['full_name'] ?? '' ) ) ) {
            return [ 'success' => false, 'error' => 'invalid_account_data' ];
        }

        $connection = null;
        try {
            $password_hash = password_hash( $password, PASSWORD_BCRYPT );
            if ( false === $password_hash ) {
                throw new RuntimeException( 'Applicant password could not be hashed.' );
            }

            $connection = $this->get_connection();
            $connection->beginTransaction();
            $insert_profile = $connection->prepare(
                'INSERT INTO HRS_PROFIL_KANDIDAT (NAMA_KANDIDAT, NAMA_LENGKAP, EMAIL, JENIS_KELAMIN, TEMPAT_LAHIR, TANGGAL_LAHIR, NOMOR_HP, ALAMAT_DOMISILI, PENDIDIKAN, DIBUAT_PADA, DIPERBARUI_PADA) VALUES (:candidate_name, :full_name, :email, :gender, :birth_place, TO_DATE(:birth_date, \'YYYY-MM-DD\'), :phone, :address, :education_level, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) RETURNING KANDIDAT_ID INTO :candidate_id'
            );
            $candidate_id = 0;
            $insert_profile->bindValue( ':candidate_name', $full_name );
            $insert_profile->bindValue( ':full_name', $full_name );
            $insert_profile->bindValue( ':email', $email );
            $insert_profile->bindValue( ':gender', (string) $profile_data['gender'] );
            $insert_profile->bindValue( ':birth_place', (string) $profile_data['birth_place'] );
            $insert_profile->bindValue( ':birth_date', (string) $profile_data['birth_date'] );
            $insert_profile->bindValue( ':phone', (string) $profile_data['phone'] );
            $insert_profile->bindValue( ':address', (string) $profile_data['address'] );
            $insert_profile->bindValue( ':education_level', (string) $profile_details['education_level'] );
            $insert_profile->bindParam( ':candidate_id', $candidate_id, PDO::PARAM_INT | PDO::PARAM_INPUT_OUTPUT, 40 );
            $insert_profile->execute();

            if ( 0 >= (int) $candidate_id ) {
                throw new RuntimeException( 'Applicant master profile ID was not returned.' );
            }

            $login = $connection->prepare(
                'INSERT INTO HRS_PROFILE_KANDIDAT_LOGIN (KANDIDAT_ID, EMAIL, KATA_SANDI, STATUS_AKUN, CREATED_AT, UPDATED_AT) VALUES (:candidate_id, :email, :password_hash, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) RETURNING PROFILE_KANDIDAT_LOGIN INTO :login_id'
            );
            $login_id = 0;
            $login->bindValue( ':candidate_id', (int) $candidate_id, PDO::PARAM_INT );
            $login->bindValue( ':email', $email );
            $login->bindValue( ':password_hash', $password_hash );
            $login->bindValue( ':status', 'ACTIVE' );
            $login->bindParam( ':login_id', $login_id, PDO::PARAM_INT | PDO::PARAM_INPUT_OUTPUT, 40 );
            $login->execute();

            if ( 0 >= (int) $login_id ) {
                throw new RuntimeException( 'Applicant login ID was not returned.' );
            }
            $this->save_applicant_profile_details( $connection, (string) $candidate_id, $profile_details );
            $connection->commit();
            return [
                'success' => true,
                'account' => [ 'id' => (string) $login_id, 'profile_id' => (string) $candidate_id, 'email' => $email, 'full_name' => $full_name ],
            ];
        } catch ( PDOException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            if ( $this->is_unique_violation( $exception ) ) {
                return [ 'success' => false, 'error' => 'email_exists' ];
            }
            if ( $this->is_missing_schema_object( $exception ) ) {
                $this->log_error( 'Applicant account creation requires an unapplied Oracle migration', $exception );
                return [ 'success' => false, 'error' => 'schema_not_ready' ];
            }
            $this->log_error( 'Applicant account creation failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        } catch ( RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_error( 'Applicant account creation failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Verify an applicant's Oracle-backed credentials.
     *
     * @return array{success: bool, account?: array{id: string, profile_id: string, email: string, full_name: string}, error?: string}
     */
    public function authenticate_applicant_account( string $email, string $password ): array {
        $email = strtolower( trim( $email ) );
        if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) || '' === $password ) {
            return [ 'success' => false, 'error' => 'invalid_credentials' ];
        }

        try {
            $statement = $this->get_connection()->prepare(
                'SELECT l.profile_kandidat_login AS "id", l.kandidat_id AS "profile_id", l.email AS "email", NVL(p.nama_lengkap, p.nama_kandidat) AS "full_name", l.kata_sandi AS "password_hash", l.status_akun AS "status" FROM HRS_PROFILE_KANDIDAT_LOGIN l JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = l.kandidat_id WHERE LOWER(TRIM(l.email)) = :email'
            );
            $statement->execute( [ 'email' => $email ] );
            $account = $statement->fetch( PDO::FETCH_ASSOC );

            if ( ! $account || ! password_verify( $password, (string) $account['password_hash'] ) ) {
                return [ 'success' => false, 'error' => 'invalid_credentials' ];
            }
            if ( 'ACTIVE' !== strtoupper( (string) $account['status'] ) ) {
                return [ 'success' => false, 'error' => 'inactive_account' ];
            }

            if ( password_needs_rehash( (string) $account['password_hash'], PASSWORD_BCRYPT ) ) {
                $password_hash = password_hash( $password, PASSWORD_BCRYPT );
                if ( false === $password_hash ) {
                    throw new RuntimeException( 'Applicant password could not be rehashed.' );
                }
                $update = $this->get_connection()->prepare(
                    'UPDATE HRS_PROFILE_KANDIDAT_LOGIN SET KATA_SANDI = :password_hash, UPDATED_AT = CURRENT_TIMESTAMP WHERE PROFILE_KANDIDAT_LOGIN = :login_id AND STATUS_AKUN = :status'
                );
                $update->execute( [ 'password_hash' => $password_hash, 'login_id' => $account['id'], 'status' => 'ACTIVE' ] );
            }

            return [
                'success' => true,
                'account' => [
                    'id' => (string) $account['id'],
                    'profile_id' => (string) $account['profile_id'],
                    'email' => (string) $account['email'],
                    'full_name' => (string) $account['full_name'],
                ],
            ];
        } catch ( PDOException $exception ) {
            $this->log_error( 'Applicant Oracle authentication failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        } catch ( RuntimeException $exception ) {
            $this->log_error( 'Applicant Oracle authentication failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Load an active candidate account and its actual Oracle profile.
     *
     * @return array{success: bool, account?: array<string, mixed>, error?: string}
     */
    public function get_applicant_account( string $login_id ): array {
        if ( ! ctype_digit( $login_id ) || '0' === $login_id ) {
            return [ 'success' => false, 'error' => 'invalid_account' ];
        }
        try {
            $statement = $this->get_connection()->prepare(
                'SELECT l.profile_kandidat_login AS "id", l.kandidat_id AS "profile_id", l.email AS "email", l.status_akun AS "status", NVL(p.nama_lengkap, p.nama_kandidat) AS "full_name", p.jenis_kelamin AS "gender", p.tempat_lahir AS "birth_place", TO_CHAR(p.tanggal_lahir, \'YYYY-MM-DD\') AS "birth_date", NVL(p.nomor_hp, p.nomor_telepon) AS "phone", p.alamat_domisili AS "address", p.kota AS "city", p.provinsi AS "province", p.pendidikan AS "education" FROM HRS_PROFILE_KANDIDAT_LOGIN l JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = l.kandidat_id WHERE l.profile_kandidat_login = :login_id'
            );
            $statement->execute( [ 'login_id' => $login_id ] );
            $account = $statement->fetch( PDO::FETCH_ASSOC );
            if ( ! is_array( $account ) ) {
                return [ 'success' => false, 'error' => 'account_not_found' ];
            }
            if ( 'ACTIVE' !== strtoupper( (string) $account['status'] ) ) {
                return [ 'success' => false, 'error' => 'inactive_account' ];
            }
            foreach ( $account as &$value ) {
                if ( is_resource( $value ) || ( is_object( $value ) && method_exists( $value, 'load' ) ) ) {
                    $value = $this->oracle_lob_to_string( $value );
                } else {
                    $value = (string) $value;
                }
            }
            unset( $value );
            if ( preg_match( '/^Resource id #\d+$/i', trim( (string) ( $account['address'] ?? '' ) ) ) ) {
                $account['address'] = '';
            }
            $account['profile_details'] = [];
            $account['profile_details_error'] = false;
            try {
                $details_statement = $this->get_connection()->prepare(
                    'SELECT DATA_PROFIL FROM HRS_PROFIL_KANDIDAT_DETAIL WHERE KANDIDAT_ID = :profile_id'
                );
                $details_statement->execute( [ 'profile_id' => $account['profile_id'] ] );
                $account['profile_details'] = $this->decode_applicant_profile_details( $details_statement->fetchColumn() );
            } catch ( PDOException | RuntimeException $exception ) {
                $this->log_error( 'Applicant Oracle extended profile lookup failed', $exception );
                $account['profile_details_error'] = true;
            }
            return [ 'success' => true, 'account' => $account ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'Applicant Oracle account lookup failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Change an applicant login email and keep its linked profile email in sync.
     *
     * @return array{success: bool, error?: string}
     */
    public function update_applicant_account_email( string $full_name, string $old_email, string $new_email ): array {
        $full_name = trim( $full_name );
        $old_email = strtolower( trim( $old_email ) );
        $new_email = strtolower( trim( $new_email ) );
        if ( '' === $full_name || 255 < strlen( $full_name ) || ! filter_var( $old_email, FILTER_VALIDATE_EMAIL ) || 50 < strlen( $new_email ) || ! filter_var( $new_email, FILTER_VALIDATE_EMAIL ) || $old_email === $new_email ) {
            return [ 'success' => false, 'error' => 'invalid_email_change' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $lookup = $connection->prepare(
                'SELECT l.PROFILE_KANDIDAT_LOGIN AS "login_id", l.KANDIDAT_ID AS "profile_id" FROM HRS_PROFILE_KANDIDAT_LOGIN l JOIN HRS_PROFIL_KANDIDAT p ON p.KANDIDAT_ID = l.KANDIDAT_ID WHERE LOWER(TRIM(l.EMAIL)) = :old_email AND UPPER(TRIM(NVL(p.NAMA_LENGKAP, p.NAMA_KANDIDAT))) = :full_name FOR UPDATE OF l.EMAIL, p.EMAIL'
            );
            $lookup->execute(
                [
                    'old_email' => $old_email,
                    'full_name' => strtoupper( $full_name ),
                ]
            );
            $accounts = $lookup->fetchAll( PDO::FETCH_ASSOC );
            if ( 0 === count( $accounts ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'applicant_not_found' ];
            }
            if ( 1 !== count( $accounts ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'applicant_ambiguous' ];
            }

            $login_id = (string) $accounts[0]['login_id'];
            $profile_id = (string) $accounts[0]['profile_id'];
            $duplicate = $connection->prepare(
                'SELECT COUNT(*) FROM HRS_PROFILE_KANDIDAT_LOGIN WHERE LOWER(TRIM(EMAIL)) = :new_email AND PROFILE_KANDIDAT_LOGIN <> :login_id'
            );
            $duplicate->execute(
                [
                    'new_email' => $new_email,
                    'login_id' => $login_id,
                ]
            );
            if ( 0 < (int) $duplicate->fetchColumn() ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'email_exists' ];
            }

            $update_login = $connection->prepare(
                'UPDATE HRS_PROFILE_KANDIDAT_LOGIN SET EMAIL = :email, UPDATED_AT = CURRENT_TIMESTAMP WHERE PROFILE_KANDIDAT_LOGIN = :login_id AND LOWER(TRIM(EMAIL)) = :old_email'
            );
            $update_login->execute(
                [
                    'email' => $new_email,
                    'login_id' => $login_id,
                    'old_email' => $old_email,
                ]
            );
            if ( 1 !== $update_login->rowCount() ) {
                throw new RuntimeException( 'Applicant login email changed while the update was in progress.' );
            }

            $update_profile = $connection->prepare(
                'UPDATE HRS_PROFIL_KANDIDAT SET EMAIL = :email, DIPERBARUI_PADA = CURRENT_TIMESTAMP WHERE KANDIDAT_ID = :profile_id'
            );
            $update_profile->execute(
                [
                    'email' => $new_email,
                    'profile_id' => $profile_id,
                ]
            );
            if ( 1 !== $update_profile->rowCount() ) {
                throw new RuntimeException( 'Applicant profile email could not be updated.' );
            }

            $connection->commit();
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            if ( $exception instanceof PDOException && $this->is_unique_violation( $exception ) ) {
                return [ 'success' => false, 'error' => 'email_exists' ];
            }
            $this->log_error( 'Applicant Oracle email update failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Directly update a candidate's email address by candidate_id in both profile and login tables.
     *
     * @param int $candidate_id
     * @param string $new_email
     * @return array{success: bool, error?: string}
     */
    public function update_candidate_email( int $candidate_id, string $new_email ): array {
        $new_email = strtolower( trim( $new_email ) );
        if ( $candidate_id <= 0 || ! filter_var( $new_email, FILTER_VALIDATE_EMAIL ) ) {
            return [ 'success' => false, 'error' => 'invalid_input' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();

            $stmt1 = $connection->prepare( 'UPDATE HRS_PROFIL_KANDIDAT SET EMAIL = :email WHERE KANDIDAT_ID = :id' );
            $stmt1->execute( [ 'email' => $new_email, 'id' => $candidate_id ] );

            $stmt2 = $connection->prepare( 'UPDATE HRS_PROFILE_KANDIDAT_LOGIN SET EMAIL = :email WHERE KANDIDAT_ID = :id' );
            $stmt2->execute( [ 'email' => $new_email, 'id' => $candidate_id ] );

            $connection->commit();
            return [ 'success' => true ];
        } catch ( Throwable $e ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => $e->getMessage() ];
        }
    }

    /**
     * Update candidate profile fields and their extended profile details.
     *
     * @param array<string, mixed> $profile
     * @return array{success: bool, error?: string}
     */
    public function update_applicant_profile( string $login_id, array $profile ): array {
        if ( ! ctype_digit( $login_id ) || '0' === $login_id || '' === trim( $profile['full_name'] ?? '' ) || 255 < strlen( $profile['full_name'] ?? '' ) || 50 < strlen( $profile['email'] ?? '' ) || ! filter_var( $profile['email'] ?? '', FILTER_VALIDATE_EMAIL ) || 100 < strlen( $profile['gender'] ?? '' ) || 255 < strlen( $profile['birth_place'] ?? '' ) || 19 < strlen( $profile['phone'] ?? '' ) || 100 < strlen( $profile['address'] ?? '' ) || ! is_array( $profile['profile_details'] ?? null ) ) {
            return [ 'success' => false, 'error' => 'invalid_profile_data' ];
        }
        $date = $profile['birth_date'] ?? '';
        if ( '' !== $date && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
            return [ 'success' => false, 'error' => 'invalid_profile_data' ];
        }
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $lookup = $connection->prepare( 'SELECT kandidat_id FROM HRS_PROFILE_KANDIDAT_LOGIN WHERE profile_kandidat_login = :id AND status_akun = :status' );
            $lookup->execute( [ 'id' => $login_id, 'status' => 'ACTIVE' ] );
            $profile_id = $lookup->fetchColumn();
            if ( false === $profile_id ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'account_not_found' ];
            }
            $clean_address = trim( (string) ( $profile['address'] ?? '' ) );
            if ( preg_match( '/^Resource id #\d+$/i', $clean_address ) ) {
                $clean_address = '';
            }

            $update_profile = $connection->prepare(
                'UPDATE HRS_PROFIL_KANDIDAT SET NAMA_KANDIDAT = :candidate_name, NAMA_LENGKAP = :full_name, EMAIL = :email, JENIS_KELAMIN = :gender, TEMPAT_LAHIR = :birth_place, TANGGAL_LAHIR = TO_DATE(:birth_date, \'YYYY-MM-DD\'), NOMOR_HP = :phone, ALAMAT_DOMISILI = :address, KOTA = :city, PROVINSI = :province, PENDIDIKAN = :education_level, DIPERBARUI_PADA = CURRENT_TIMESTAMP WHERE KANDIDAT_ID = :profile_id'
            );
            $update_profile->execute(
                [
                    'candidate_name' => trim( $profile['full_name'] ),
                    'full_name' => trim( $profile['full_name'] ),
                    'email' => strtolower( trim( $profile['email'] ) ),
                    'gender' => $profile['gender'],
                    'birth_place' => $profile['birth_place'],
                    'birth_date' => '' === $date ? null : $date,
                    'phone' => $profile['phone'],
                    'address' => $clean_address,
                    'city' => (string) ( $profile['city'] ?? '' ),
                    'province' => (string) ( $profile['province'] ?? '' ),
                    'education_level' => $profile['profile_details']['education_level'],
                    'profile_id' => $profile_id,
                ]
            );
            $update_login = $connection->prepare(
                'UPDATE HRS_PROFILE_KANDIDAT_LOGIN SET EMAIL = :email, JENIS_KELAMIN = :gender, TEMPAT_LAHIR = :birth_place, TANGGAL_LAHIR = TO_DATE(:birth_date, \'YYYY-MM-DD\'), NOMOR_TELEPON = CASE WHEN :phone_null IS NULL THEN NULL ELSE TO_NUMBER(:phone_value) END, ALAMAT = :address, KOTA = :city, PROVINSI = :province, UPDATED_AT = CURRENT_TIMESTAMP WHERE PROFILE_KANDIDAT_LOGIN = :login_id'
            );
            $phone = '' === $profile['phone'] ? null : $profile['phone'];
            $update_login->execute(
                [
                    'email' => strtolower( trim( $profile['email'] ) ),
                    'gender' => $profile['gender'],
                    'birth_place' => $profile['birth_place'],
                    'birth_date' => '' === $date ? null : $date,
                    'phone_null' => $phone,
                    'phone_value' => $phone,
                    'address' => $clean_address,
                    'city' => $profile['city'],
                    'province' => $profile['province'],
                    'login_id' => $login_id,
                ]
            );
            $this->save_applicant_profile_details( $connection, (string) $profile_id, $profile['profile_details'] );
            $connection->commit();
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( isset( $connection ) && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            if ( $exception instanceof PDOException && $this->is_unique_violation( $exception ) ) {
                return [ 'success' => false, 'error' => 'email_exists' ];
            }
            $this->log_error( 'Applicant Oracle profile update failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Change the password for one active candidate account.
     *
     * @return array{success: bool, error?: string}
     */
    public function change_applicant_password( string $login_id, string $current_password, string $new_password ): array {
        if ( ! ctype_digit( $login_id ) || '0' === $login_id || '' === $current_password || 10 > strlen( $new_password ) ) {
            return [ 'success' => false, 'error' => 'invalid_password_data' ];
        }
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $lookup = $connection->prepare( 'SELECT KATA_SANDI FROM HRS_PROFILE_KANDIDAT_LOGIN WHERE PROFILE_KANDIDAT_LOGIN = :id AND STATUS_AKUN = :status FOR UPDATE' );
            $lookup->execute( [ 'id' => $login_id, 'status' => 'ACTIVE' ] );
            $hash = $lookup->fetchColumn();
            if ( false === $hash || ! password_verify( $current_password, (string) $hash ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'invalid_current_password' ];
            }
            $new_hash = password_hash( $new_password, PASSWORD_BCRYPT );
            if ( false === $new_hash ) {
                throw new RuntimeException( 'Applicant password could not be hashed.' );
            }
            $update = $connection->prepare( 'UPDATE HRS_PROFILE_KANDIDAT_LOGIN SET KATA_SANDI = :password_hash, UPDATED_AT = CURRENT_TIMESTAMP WHERE PROFILE_KANDIDAT_LOGIN = :id' );
            $update->execute( [ 'password_hash' => $new_hash, 'id' => $login_id ] );
            $connection->commit();
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( isset( $connection ) && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_error( 'Applicant Oracle password update failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /** @return array<int, array<string, string>> */
    public function get_applicant_applications( string $login_id ): array {
        if ( ! ctype_digit( $login_id ) || '0' === $login_id ) {
            return [];
        }
        $token_column = $this->get_application_token_column_expression();
        if ( null === $token_column ) {
            return [];
        }
        return $this->fetch_all(
            'SELECT l.lamaran_id AS "id", ' . $token_column . ' AS "token", l.detail_lowongan_id AS "vacancy_id", d.judul_pekerjaan AS "title", k.nama_dealer AS "location", NVL(d.nama_departement, k.nama_departemen) AS "department", TO_CHAR(NVL(l.created_at, l.tanggal_melamar), \'YYYY-MM-DD HH24:MI:SS\') AS "created_at", l.status_terkini AS "status", l.status_akhir AS "final_status", (SELECT MAX(r.tahap_seleksi) KEEP (DENSE_RANK LAST ORDER BY r.tanggal_status, r.riwayat_status_id) FROM HRS_RIWAYAT_STATUS_PELAMAR r WHERE r.lamaran_id = l.lamaran_id) AS "latest_stage" FROM HRS_LAMARAN l JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id WHERE (l.profile_kandidat_id = :login_id OR l.profile_kandidat_id IN (SELECT profile_kandidat_login FROM HRS_PROFILE_KANDIDAT_LOGIN WHERE kandidat_id = :login_id) OR l.profile_kandidat_id IN (SELECT kandidat_id FROM HRS_PROFILE_KANDIDAT_LOGIN WHERE profile_kandidat_login = :login_id)) ORDER BY NVL(l.created_at, l.tanggal_melamar) DESC, l.lamaran_id DESC',
            [ 'login_id' => $login_id ]
        );
    }

    /** @return array<string, string>|null */
    public function get_applicant_application( string $login_id, string $application_id ): ?array {
        if ( ! ctype_digit( $login_id ) || '0' === $login_id || ! ctype_digit( $application_id ) || '0' === $application_id ) {
            return null;
        }
        $token_column = $this->get_application_token_column_expression();
        if ( null === $token_column ) {
            return null;
        }
        $rows = $this->fetch_all(
            'SELECT l.lamaran_id AS "id", ' . $token_column . ' AS "token", l.detail_lowongan_id AS "vacancy_id", d.judul_pekerjaan AS "title", k.nama_dealer AS "location", NVL(d.nama_departement, k.nama_departemen) AS "department", d.departement_id AS "department_id", TO_CHAR(NVL(l.created_at, l.tanggal_melamar), \'YYYY-MM-DD HH24:MI:SS\') AS "created_at", l.status_terkini AS "status", l.status_akhir AS "final_status" FROM HRS_LAMARAN l JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id WHERE (l.profile_kandidat_id = :login_id OR l.profile_kandidat_id IN (SELECT profile_kandidat_login FROM HRS_PROFILE_KANDIDAT_LOGIN WHERE kandidat_id = :login_id) OR l.profile_kandidat_id IN (SELECT kandidat_id FROM HRS_PROFILE_KANDIDAT_LOGIN WHERE profile_kandidat_login = :login_id)) AND l.lamaran_id = :application_id',
            [ 'login_id' => $login_id, 'application_id' => $application_id ]
        );
        return $rows[0] ?? null;
    }

    /** @return array<string, string>|null */
    public function get_applicant_application_by_token( string $login_id, string $application_token ): ?array {
        if ( ! ctype_digit( $login_id ) || '0' === $login_id || ! preg_match( '/^DAW-\d{4}-[A-F0-9]{32}$/', $application_token ) ) {
            return null;
        }
        $token_column = $this->get_application_token_column_expression();
        if ( null === $token_column || 'l.application_token' !== $token_column ) {
            return null;
        }
        $rows = $this->fetch_all(
            'SELECT l.lamaran_id AS "id", l.application_token AS "token", l.detail_lowongan_id AS "vacancy_id", d.judul_pekerjaan AS "title", k.nama_dealer AS "location", NVL(d.nama_departement, k.nama_departemen) AS "department", TO_CHAR(NVL(l.created_at, l.tanggal_melamar), \'YYYY-MM-DD HH24:MI:SS\') AS "created_at", l.status_terkini AS "status", l.status_akhir AS "final_status" FROM HRS_LAMARAN l JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id WHERE l.profile_kandidat_id = :login_id AND l.application_token = :application_token',
            [ 'login_id' => $login_id, 'application_token' => $application_token ]
        );
        return $rows[0] ?? null;
    }

    /** @return array<int, array<string, string>> */
    public function get_applicant_application_timeline( string $login_id, string $application_id ): array {
        if ( null === $this->get_applicant_application( $login_id, $application_id ) ) {
            return [];
        }
        return $this->fetch_all(
            'SELECT r.tahap_seleksi AS "stage", r.status_seleksi AS "status", TO_CHAR(r.tanggal_status, \'YYYY-MM-DD HH24:MI:SS\') AS "changed_at", r.keterangan_pelamar AS "note" FROM HRS_RIWAYAT_STATUS_PELAMAR r JOIN HRS_LAMARAN l ON l.lamaran_id = r.lamaran_id WHERE l.profile_kandidat_id = :login_id AND l.lamaran_id = :application_id ORDER BY r.tanggal_status, r.riwayat_status_id',
            [ 'login_id' => $login_id, 'application_id' => $application_id ]
        );
    }

    public function has_completed_psychotest_for_application( string $application_id ): bool {
        $this->last_error = null;
        if ( ! ctype_digit( $application_id ) || '0' === $application_id ) {
            $this->last_error = 'Invalid psychotest application lookup.';
            return false;
        }
        if ( ! $this->has_psychotest_candidate_score_columns() ) {
            $this->last_error = 'Application-specific psychotest results are unavailable.';
            return false;
        }

        try {
            return $this->application_has_completed_psychotest( $this->get_connection(), $application_id );
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_oracle_failure( 'Psychotest completion lookup failed', $exception );
            return false;
        }
    }

    /** @return array{confirmed: bool, confirmed_at: string, reminder_sent: bool}|null */
    public function get_psychotest_attendance( string $login_id, string $application_id ): ?array {
        if ( ! ctype_digit( $login_id ) || '0' === $login_id || ! ctype_digit( $application_id ) || '0' === $application_id ) {
            return null;
        }
        $this->last_error = null;
        try {
            $statement = $this->get_connection()->prepare(
                'SELECT c.attendance_confirmed AS "confirmed", TO_CHAR(c.confirmed_at, \'YYYY-MM-DD HH24:MI:SS\') AS "confirmed_at", CASE WHEN c.email_reminder_sent_at IS NULL THEN \'N\' ELSE \'Y\' END AS "reminder_sent" FROM HRS_KONFIRMASI_PSIKOTES c JOIN HRS_LAMARAN l ON l.lamaran_id = c.lamaran_id WHERE l.profile_kandidat_id = :login_id AND l.lamaran_id = :application_id'
            );
            $statement->execute( [ 'login_id' => $login_id, 'application_id' => $application_id ] );
            $attendance = $statement->fetch( PDO::FETCH_ASSOC );
            if ( ! is_array( $attendance ) ) {
                return null;
            }

            return [
                'confirmed' => 'Y' === strtoupper( (string) $attendance['confirmed'] ),
                'confirmed_at' => (string) $attendance['confirmed_at'],
                'reminder_sent' => 'Y' === strtoupper( (string) $attendance['reminder_sent'] ),
            ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_oracle_failure( 'Psychotest attendance lookup failed', $exception );
            return null;
        }
    }

    /** @return array{success: bool, error?: string} */
    public function confirm_psychotest_attendance( string $login_id, string $application_id ): array {
        if ( ! ctype_digit( $login_id ) || '0' === $login_id || ! ctype_digit( $application_id ) || '0' === $application_id ) {
            return [ 'success' => false, 'error' => 'invalid_application' ];
        }

        try {
            $statement = $this->get_connection()->prepare(
                'MERGE INTO HRS_KONFIRMASI_PSIKOTES c USING (SELECT l.lamaran_id, l.profile_kandidat_id FROM HRS_LAMARAN l WHERE l.profile_kandidat_id = :login_id AND l.lamaran_id = :application_id) a ON (c.lamaran_id = a.lamaran_id) WHEN MATCHED THEN UPDATE SET c.profile_kandidat_id = a.profile_kandidat_id, c.attendance_confirmed = \'Y\', c.confirmed_at = CURRENT_TIMESTAMP WHEN NOT MATCHED THEN INSERT (lamaran_id, profile_kandidat_id, attendance_confirmed, confirmed_at) VALUES (a.lamaran_id, a.profile_kandidat_id, \'Y\', CURRENT_TIMESTAMP)'
            );
            $statement->execute( [ 'login_id' => $login_id, 'application_id' => $application_id ] );
            if ( 0 === $statement->rowCount() ) {
                return [ 'success' => false, 'error' => 'application_not_found' ];
            }
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_oracle_failure( 'Psychotest attendance confirmation failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /** @return array{success: bool, error?: string} */
    public function update_psychotest_attendance_time( string $login_id, string $application_id, string $local_datetime ): array {
        if (
            ! ctype_digit( $login_id )
            || '0' === $login_id
            || ! ctype_digit( $application_id )
            || '0' === $application_id
            || ! preg_match( '/^\d{4}-\d{2}-\d{2}T(?:[01]\d|2[0-3]):[0-5]\d$/', $local_datetime )
        ) {
            return [ 'success' => false, 'error' => 'invalid_datetime' ];
        }

        try {
            $connection = $this->get_connection();
            $check = $connection->prepare(
                'SELECT COUNT(*) FROM HRS_KONFIRMASI_PSIKOTES c JOIN HRS_LAMARAN l ON l.lamaran_id = c.lamaran_id WHERE c.lamaran_id = :application_id AND c.profile_kandidat_id = :login_id AND c.attendance_confirmed = \'Y\' AND l.profile_kandidat_id = :application_login_id'
            );
            $check->execute(
                [
                    'application_id' => $application_id,
                    'login_id' => $login_id,
                    'application_login_id' => $login_id,
                ]
            );
            if ( 1 !== (int) $check->fetchColumn() ) {
                return [ 'success' => false, 'error' => 'confirmation_not_found' ];
            }

            $statement = $connection->prepare(
                'UPDATE HRS_KONFIRMASI_PSIKOTES SET confirmed_at = TO_TIMESTAMP(:confirmed_at, \'YYYY-MM-DD"T"HH24:MI\') WHERE lamaran_id = :application_id AND profile_kandidat_id = :login_id AND attendance_confirmed = \'Y\''
            );
            $statement->execute(
                [
                    'confirmed_at' => $local_datetime,
                    'application_id' => $application_id,
                    'login_id' => $login_id,
                ]
            );
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_oracle_failure( 'Psychotest attendance time update failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /** @return array{success: bool, error?: string} */
    public function mark_psychotest_reminder_sent( string $login_id, string $application_id ): array {
        if ( ! ctype_digit( $login_id ) || '0' === $login_id || ! ctype_digit( $application_id ) || '0' === $application_id ) {
            return [ 'success' => false, 'error' => 'invalid_application' ];
        }

        try {
            $statement = $this->get_connection()->prepare(
                'UPDATE HRS_KONFIRMASI_PSIKOTES SET email_reminder_sent_at = CURRENT_TIMESTAMP WHERE lamaran_id = :application_id AND attendance_confirmed = \'Y\' AND EXISTS (SELECT 1 FROM HRS_LAMARAN l WHERE l.lamaran_id = HRS_KONFIRMASI_PSIKOTES.lamaran_id AND l.profile_kandidat_id = :login_id)'
            );
            $statement->execute( [ 'application_id' => $application_id, 'login_id' => $login_id ] );
            return 0 < $statement->rowCount()
                ? [ 'success' => true ]
                : [ 'success' => false, 'error' => 'confirmation_not_found' ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_oracle_failure( 'Psychotest reminder status update failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Get details for attendance reminder email.
     *
     * @return array{application_id: string, applicant_id: string, applicant_name: string, applicant_email: string, title: string, location: string, confirmed_at: string}|null
     */
    public function get_attendance_reminder_details( string $application_id ): ?array {
        if ( ! ctype_digit( $application_id ) || '0' === $application_id ) {
            return null;
        }

        try {
            $rows = $this->fetch_all(
                'SELECT c.lamaran_id AS "application_id",
                        c.profile_kandidat_id AS "applicant_id",
                        NVL(p.nama_lengkap, p.nama_kandidat) AS "applicant_name",
                        NVL(p.email, pkl.email) AS "applicant_email",
                        NVL(d.judul_pekerjaan, k.judul_pekerjaan) AS "title",
                        NVL(k.nama_dealer, d.lokasi_penempatan) AS "location",
                        TO_CHAR(c.confirmed_at, \'YYYY-MM-DD HH24:MI:SS\') AS "confirmed_at"
                 FROM HRS_KONFIRMASI_PSIKOTES c
                 JOIN HRS_LAMARAN l ON l.lamaran_id = c.lamaran_id
                 LEFT JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id
                 LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id
                 LEFT JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
                 LEFT JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = NVL(pkl.kandidat_id, c.profile_kandidat_id)
                 WHERE c.lamaran_id = :application_id
                   AND c.attendance_confirmed = \'Y\'
                   AND c.confirmed_at IS NOT NULL',
                [ 'application_id' => $application_id ]
            );
            return $rows[0] ?? null;
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_oracle_failure( 'Attendance reminder details lookup failed', $exception );
            return null;
        }
    }

    /**
     * Get all confirmed psychotest attendances that have a valid confirmed_at timestamp.
     *
     * @return array<int, array{application_id: string, applicant_id: string, applicant_name: string, applicant_email: string, title: string, location: string, confirmed_at: string}>
     */
    public function get_confirmed_psychotest_attendances(): array {
        try {
            return $this->fetch_all(
                'SELECT c.lamaran_id AS "application_id",
                        c.profile_kandidat_id AS "applicant_id",
                        NVL(p.nama_lengkap, p.nama_kandidat) AS "applicant_name",
                        NVL(p.email, pkl.email) AS "applicant_email",
                        NVL(d.judul_pekerjaan, k.judul_pekerjaan) AS "title",
                        NVL(k.nama_dealer, d.lokasi_penempatan) AS "location",
                        TO_CHAR(c.confirmed_at, \'YYYY-MM-DD HH24:MI:SS\') AS "confirmed_at"
                 FROM HRS_KONFIRMASI_PSIKOTES c
                 JOIN HRS_LAMARAN l ON l.lamaran_id = c.lamaran_id
                 LEFT JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id
                 LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id
                 LEFT JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
                 LEFT JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = NVL(pkl.kandidat_id, c.profile_kandidat_id)
                 WHERE c.attendance_confirmed = \'Y\'
                   AND c.confirmed_at IS NOT NULL'
            );
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_oracle_failure( 'Confirmed psychotest attendances lookup failed', $exception );
            return [];
        }
    }

    /**
     * Verify a portal account stored in HRS_ROLE_AKSES.
     *
     * @return array{success: bool, account?: array{type: string, id: string, email: string, username: string, display_name: string, department_id: string, department: string}, error?: string}
     */
    public function authenticate_portal_account( string $target, string $identifier, string $password ): array {
        $identifier = strtolower( trim( $identifier ) );
        if ( ! in_array( $target, [ 'hr', 'user_department' ], true ) || '' === $identifier || '' === $password ) {
            return [ 'success' => false, 'error' => 'invalid_credentials' ];
        }

        try {
            if ( 'hr' === $target ) {
                if ( ! filter_var( $identifier, FILTER_VALIDATE_EMAIL ) && 100 < strlen( $identifier ) ) {
                    return [ 'success' => false, 'error' => 'invalid_credentials' ];
                }

                $statement = $this->get_connection()->prepare(
                    'SELECT role_akses_id AS "id", email AS "email", username AS "username", NVL(nama_lengkap, username) AS "display_name", kata_sandi AS "password_hash", status_akun AS "status" FROM hrs_role_akses WHERE (LOWER(email) = :email OR LOWER(username) = :username) AND peran = :role'
                );
                $statement->execute( [ 'email' => $identifier, 'username' => $identifier, 'role' => 'ADMIN_HR' ] );
                $rows = $statement->fetchAll( PDO::FETCH_ASSOC );
                if ( 1 !== count( $rows ) ) {
                    return [ 'success' => false, 'error' => 'invalid_credentials' ];
                }

                $row = $rows[0];
                $account = [
                    'type'          => 'hr',
                    'id'            => (string) $row['id'],
                    'email'         => (string) $row['email'],
                    'username'      => ! empty( $row['username'] ) ? (string) $row['username'] : (string) $row['email'],
                    'display_name'  => ! empty( $row['username'] ) ? (string) $row['username'] : (string) $row['email'],
                    'department_id' => '',
                    'department'    => '',
                ];
                $password_column = 'kata_sandi';
                $id_column = 'role_akses_id';
            } else {
                $statement = $this->get_connection()->prepare(
                    'SELECT role_akses_id AS "id", username AS "username", NVL(nama_lengkap, username) AS "display_name", email AS "email", kata_sandi AS "password_hash", departemen_id AS "department_id", nama_departemen AS "department", status_akun AS "status" FROM hrs_role_akses WHERE (LOWER(email) = :email OR LOWER(username) = :username) AND peran = :role'
                );
                $statement->execute( [ 'email' => $identifier, 'username' => $identifier, 'role' => 'KEPALA_DEPARTEMEN' ] );
                $rows = $statement->fetchAll( PDO::FETCH_ASSOC );
                if ( 1 !== count( $rows ) ) {
                    return [ 'success' => false, 'error' => 'invalid_credentials' ];
                }

                $row = $rows[0];
                $account = [
                    'type'          => 'user_department',
                    'id'            => (string) $row['id'],
                    'email'         => (string) $row['email'],
                    'username'      => (string) $row['username'],
                    'display_name'  => (string) $row['username'],
                    'department_id' => (string) $row['department_id'],
                    'department'    => (string) $row['department'],
                ];
                $password_column = 'kata_sandi';
                $id_column = 'role_akses_id';
            }

            if ( ! password_verify( $password, (string) $row['password_hash'] ) ) {
                return [ 'success' => false, 'error' => 'invalid_credentials' ];
            }

            if ( 'ACTIVE' !== strtoupper( (string) $row['status'] ) ) {
                return [ 'success' => false, 'error' => 'inactive_account' ];
            }

            if ( password_needs_rehash( (string) $row['password_hash'], PASSWORD_DEFAULT ) ) {
                $password_hash = password_hash( $password, PASSWORD_DEFAULT );
                if ( false === $password_hash ) {
                    throw new RuntimeException( 'Portal account password could not be rehashed.' );
                }
                $update = $this->get_connection()->prepare(
                    'UPDATE hrs_role_akses SET ' . $password_column . ' = :password_hash WHERE ' . $id_column . ' = :account_id'
                );
                $update->execute( [ 'password_hash' => $password_hash, 'account_id' => $account['id'] ] );
            }

            return [ 'success' => true, 'account' => $account ];
        } catch ( PDOException $exception ) {
            $this->log_error( 'Portal Oracle authentication failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        } catch ( RuntimeException $exception ) {
            $this->log_error( 'Portal Oracle authentication failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Create an Oracle-backed HR account with a PHP password hash.
     *
     * @return array{success: bool, error?: string}
     */
    public function create_hr_account( string $username, string $full_name, string $email, string $department, string $password ): array {
        $username = trim( $username );
        $full_name = trim( $full_name );
        $email = strtolower( trim( $email ) );
        if ( '' === $username || strlen( $username ) > 100 || '' === $full_name || strlen( $full_name ) > 100 || ! filter_var( $email, FILTER_VALIDATE_EMAIL ) || strlen( $email ) > 254 || '' === $department || strlen( $department ) > 100 || strlen( $password ) < 8 ) {
            return [ 'success' => false, 'error' => 'invalid_account_data' ];
        }

        try {
            $password_hash = password_hash( $password, PASSWORD_DEFAULT );
            if ( false === $password_hash ) {
                throw new RuntimeException( 'HR password could not be hashed.' );
            }

            $statement = $this->get_connection()->prepare(
                'INSERT INTO hrs_role_akses (nama_pengguna, username, nama_lengkap, nama_departemen, email, kata_sandi, peran, status_akun) VALUES (:username, :username, :full_name, :department, :email, :password_hash, :role, :status)'
            );
            $statement->execute(
                [
                    'username'      => $username,
                    'full_name'     => $full_name,
                    'department'    => $department,
                    'email'         => $email,
                    'password_hash' => $password_hash,
                    'role'          => 'ADMIN_HR',
                    'status'        => 'ACTIVE',
                ]
            );
            return [ 'success' => true ];
        } catch ( PDOException $exception ) {
            if ( $this->is_unique_violation( $exception ) ) {
                return [ 'success' => false, 'error' => 'email_exists' ];
            }
            if ( $this->is_missing_schema_object( $exception ) ) {
                $this->log_error( 'HR account creation requires Oracle schema alignment', $exception );
                return [ 'success' => false, 'error' => 'schema_not_ready' ];
            }
            $this->log_error( 'HR account creation failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        } catch ( RuntimeException $exception ) {
            $this->log_error( 'HR account creation failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * @return array<int, array{id: string, name: string, status: string}>
     */
    public function get_departments(): array {
        $this->last_error = null;
        return $this->fetch_all( 'SELECT departemen_id AS "id", nama_departemen AS "name", status_departemen AS "status" FROM HRS_DEPARTEMEN WHERE status_departemen IS NULL OR status_departemen = 1 ORDER BY nama_departemen' );
    }

    /**
     * Find an active HR account for a password-reset request.
     *
     * @return array{success: bool, account?: array{id: string, email: string}, error?: string}
     */
    public function get_active_hr_account_by_email( string $email ): array {
        $email = strtolower( trim( $email ) );
        if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
            return [ 'success' => false, 'error' => 'account_not_found' ];
        }

        try {
            $statement = $this->get_connection()->prepare(
                'SELECT role_akses_id AS "id", email AS "email" FROM hrs_role_akses WHERE LOWER(email) = :email AND peran = :role AND status_akun = :status'
            );
            $statement->execute( [ 'email' => $email, 'role' => 'ADMIN_HR', 'status' => 'ACTIVE' ] );
            $rows = $statement->fetchAll( PDO::FETCH_ASSOC );
            if ( 1 !== count( $rows ) ) {
                return [ 'success' => false, 'error' => 'account_not_found' ];
            }

            return [
                'success' => true,
                'account' => [ 'id' => (string) $rows[0]['id'], 'email' => (string) $rows[0]['email'] ],
            ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'HR Oracle password reset lookup failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Find an active applicant account for a password-reset request.
     *
     * @return array{success: bool, account?: array{id: string, profile_id: string, email: string, full_name: string}, error?: string}
     */
    public function get_active_applicant_by_email( string $email ): array {
        $email = strtolower( trim( $email ) );
        if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
            return [ 'success' => false, 'error' => 'account_not_found' ];
        }

        try {
            $statement = $this->get_connection()->prepare(
                'SELECT l.profile_kandidat_login AS "id", l.kandidat_id AS "profile_id", l.email AS "email", NVL(p.nama_lengkap, p.nama_kandidat) AS "full_name", l.status_akun AS "status" FROM HRS_PROFILE_KANDIDAT_LOGIN l LEFT JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = l.kandidat_id WHERE LOWER(TRIM(l.email)) = :email AND (l.status_akun = \'ACTIVE\' OR l.status_akun IS NULL)'
            );
            $statement->execute( [ 'email' => $email ] );
            $rows = $statement->fetchAll( PDO::FETCH_ASSOC );
            if ( empty( $rows ) ) {
                return [ 'success' => false, 'error' => 'account_not_found' ];
            }

            $row = $rows[0];
            return [
                'success' => true,
                'account' => [
                    'id'         => (string) $row['id'],
                    'profile_id' => (string) ( $row['profile_id'] ?? '' ),
                    'email'      => (string) $row['email'],
                    'full_name'  => (string) ( $row['full_name'] ?? 'Pelamar' ),
                ],
            ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'Applicant Oracle password reset lookup failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Return department accounts without exposing their password hashes.
     *
     * @return array<int, array{id: string, username: string, full_name: string, email: string, department_id: string, department: string, status: string}>
     */
    public function get_department_accounts(): array {
        $this->last_error = null;
        return $this->fetch_all(
            "SELECT u.role_akses_id AS \"id\", u.username AS \"username\", NVL(u.nama_lengkap, NVL(u.username, u.email)) AS \"full_name\", u.email AS \"email\", u.departemen_id AS \"department_id\", NVL(d.nama_departemen, u.nama_departemen) AS \"department\", u.status_akun AS \"status\" FROM hrs_role_akses u LEFT JOIN HRS_DEPARTEMEN d ON d.departemen_id = u.departemen_id WHERE u.peran = 'KEPALA_DEPARTEMEN' ORDER BY u.username"
        );
    }

    /**
     * Return active HR accounts that can be explicitly assigned to User interviews.
     *
     * @return array<int, array{id: string, username: string, full_name: string, email: string, status: string}>
     */
    public function get_active_hr_accounts(): array {
        $this->last_error = null;
        return $this->fetch_all(
            "SELECT u.role_akses_id AS \"id\", u.username AS \"username\", NVL(u.nama_lengkap, NVL(u.username, u.email)) AS \"full_name\", u.email AS \"email\", u.status_akun AS \"status\"
             FROM HRS_ROLE_AKSES u
             WHERE u.peran = 'ADMIN_HR'
               AND UPPER(TRIM(u.status_akun)) = 'ACTIVE'
             ORDER BY u.username"
        );
    }

    /**
     * Count active User Department accounts for each Oracle department.
     *
     * @return array<string, int>
     */
    public function get_active_department_account_counts(): array {
        $this->last_error = null;
        $rows = $this->fetch_all(
            "SELECT u.departemen_id AS \"department_id\", COUNT(*) AS \"account_count\"
             FROM HRS_ROLE_AKSES u
             WHERE u.peran = 'KEPALA_DEPARTEMEN'
               AND UPPER(TRIM(u.status_akun)) = 'ACTIVE'
               AND u.departemen_id IS NOT NULL
             GROUP BY u.departemen_id"
        );
        $counts = [];
        foreach ( $rows as $row ) {
            $department_id = trim( (string) ( $row['department_id'] ?? '' ) );
            if ( '' !== $department_id ) {
                $counts[ $department_id ] = (int) ( $row['account_count'] ?? 0 );
            }
        }

        return $counts;
    }

    /**
     * Return all portal accounts without exposing password hashes.
     *
     * @return array<int, array{id: string, username: string, email: string, department: string, role: string, status: string}>
     */
    public function get_portal_accounts(): array {
        $this->last_error = null;
        return $this->fetch_all(
            "SELECT
                u.role_akses_id AS \"id\",
                NVL(u.nama_lengkap, NVL(u.username, u.email)) AS \"username\",
                u.nama_lengkap AS \"full_name\",
                u.email AS \"email\",
                NVL(d.nama_departemen, u.nama_departemen) AS \"department\",
                u.peran AS \"role\",
                u.status_akun AS \"status\"
            FROM HRS_ROLE_AKSES u
            LEFT JOIN HRS_DEPARTEMEN d ON d.departemen_id = u.departemen_id
            WHERE u.peran IN ('ADMIN_HR', 'KEPALA_DEPARTEMEN')
            ORDER BY u.role_akses_id"
        );
    }

    /**
     * Set the active state of one Oracle-backed department account.
     *
     * @return array{success: bool, error?: string}
     */
    public function set_department_account_status( int $account_id, string $status ): array {
        $status = strtoupper( trim( $status ) );
        if ( $account_id < 1 || ! in_array( $status, [ 'ACTIVE', 'INACTIVE' ], true ) ) {
            return [ 'success' => false, 'error' => 'invalid_account_status' ];
        }

        try {
            $statement = $this->get_connection()->prepare(
                'UPDATE hrs_role_akses SET status_akun = :status WHERE role_akses_id = :account_id AND peran = :role'
            );
            $statement->execute( [ 'status' => $status, 'account_id' => $account_id, 'role' => 'KEPALA_DEPARTEMEN' ] );
            if ( 1 !== $statement->rowCount() ) {
                return [ 'success' => false, 'error' => 'account_not_found' ];
            }

            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'Department Oracle account status update failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Create an Oracle-backed department account with a PHP password hash.
     *
     * @return array{success: bool, error?: string}
     */
    public function create_department_account( string $username, string $email, int $department_id, string $password ): array {
        $username = trim( $username );
        $email = strtolower( trim( $email ) );
        if ( '' === $username || strlen( $username ) > 100 || ! filter_var( $email, FILTER_VALIDATE_EMAIL ) || strlen( $email ) > 50 || $department_id < 1 || strlen( $password ) < 8 ) {
            return [ 'success' => false, 'error' => 'invalid_account_data' ];
        }

        try {
            $department_statement = $this->get_connection()->prepare(
                'SELECT nama_departemen FROM HRS_DEPARTEMEN WHERE departemen_id = :department_id'
            );
            $department_statement->execute( [ 'department_id' => $department_id ] );
            $department_name = $department_statement->fetchColumn();
            if ( false === $department_name ) {
                return [ 'success' => false, 'error' => 'department_not_found' ];
            }

            $password_hash = password_hash( $password, PASSWORD_DEFAULT );
            if ( false === $password_hash ) {
                throw new RuntimeException( 'Department account password could not be hashed.' );
            }

            $statement = $this->get_connection()->prepare(
                'INSERT INTO hrs_role_akses (departemen_id, nama_departemen, username, nama_lengkap, email, kata_sandi, peran, status_akun) VALUES (:department_id, :department_name, :username, :full_name, :email, :password_hash, :role, :status)'
            );
            $statement->execute(
                [
                    'department_id'   => $department_id,
                    'department_name' => (string) $department_name,
                    'username'        => $username,
                    'full_name'       => $username,
                    'email'           => $email,
                    'password_hash'   => $password_hash,
                    'role'            => 'KEPALA_DEPARTEMEN',
                    'status'          => 'ACTIVE',
                ]
            );

            return [ 'success' => true ];
        } catch ( PDOException $exception ) {
            if ( $this->is_unique_violation( $exception ) ) {
                return [ 'success' => false, 'error' => 'duplicate_account' ];
            }
            $this->log_error( 'Department Oracle account creation failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        } catch ( RuntimeException $exception ) {
            $this->log_error( 'Department Oracle account creation failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Update one department account and optionally replace its password.
     *
     * @return array{success: bool, error?: string}
     */
    public function update_department_account( int $account_id, string $username, string $full_name, string $email, int $department_id, ?string $password ): array {
        if ( $account_id < 1 || '' === $username || '' === $full_name || ! filter_var( $email, FILTER_VALIDATE_EMAIL ) || $department_id < 1 ) {
            return [ 'success' => false, 'error' => 'invalid_account_data' ];
        }
        try {
            $connection = $this->get_connection();
            $department = $connection->prepare( 'SELECT nama_departemen FROM HRS_DEPARTEMEN WHERE departemen_id = :id AND (status_departemen IS NULL OR status_departemen = 1)' );
            $department->execute( [ 'id' => $department_id ] );
            $department_name = $department->fetchColumn();
            if ( false === $department_name ) {
                return [ 'success' => false, 'error' => 'department_not_found' ];
            }
            $sql = 'UPDATE hrs_role_akses SET username = :username, nama_lengkap = :full_name, email = :email, departemen_id = :department_id, nama_departemen = :department_name';
            $params = [ 'username' => $username, 'full_name' => $full_name, 'email' => strtolower( $email ), 'department_id' => $department_id, 'department_name' => $department_name, 'id' => $account_id, 'role' => 'KEPALA_DEPARTEMEN' ];
            if ( null !== $password && strlen( $password ) >= 8 ) {
                $password_hash = password_hash( $password, PASSWORD_DEFAULT );
                if ( false === $password_hash ) {
                    return [ 'success' => false, 'error' => 'invalid_password' ];
                }
                $sql .= ', kata_sandi = :password_hash';
                $params['password_hash'] = $password_hash;
            }
            $statement = $connection->prepare( $sql . ' WHERE role_akses_id = :id AND peran = :role' );
            $statement->execute( $params );
            return 1 === $statement->rowCount() ? [ 'success' => true ] : [ 'success' => false, 'error' => 'account_not_found' ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'Department Oracle account update failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Delete one department account only.
     *
     * @return array{success: bool, error?: string}
     */
    public function delete_department_account( int $account_id ): array {
        try {
            $statement = $this->get_connection()->prepare( 'DELETE FROM hrs_role_akses WHERE role_akses_id = :id AND peran = :role' );
            $statement->execute( [ 'id' => $account_id, 'role' => 'KEPALA_DEPARTEMEN' ] );
            return 1 === $statement->rowCount() ? [ 'success' => true ] : [ 'success' => false, 'error' => 'account_not_found' ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'Department Oracle account deletion failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }

    }

    /**
     * Delete one HR account only.
     *
     * @return array{success: bool, error?: string}
     */
    public function delete_hr_account( int $account_id ): array {
        try {
            $statement = $this->get_connection()->prepare( 'DELETE FROM hrs_role_akses WHERE role_akses_id = :id AND peran = :role' );
            $statement->execute( [ 'id' => $account_id, 'role' => 'ADMIN_HR' ] );
            return 1 === $statement->rowCount() ? [ 'success' => true ] : [ 'success' => false, 'error' => 'account_not_found' ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'HR Oracle account deletion failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Replace the feature grants for one account.
     *
     * @param string[] $features
     */
    public function save_account_permissions( int $account_id, array $features ): void {
        $allowed = [ 'request_lowongan', 'user_interview', 'interview_history', 'recruitment_report' ];
        $features = array_values( array_intersect( $allowed, $features ) );
        $connection = $this->get_connection();
        $delete = $connection->prepare( 'DELETE FROM HRS_ROLE_AKSES_FITUR WHERE ROLE_AKSES_ID = :id' );
        $delete->execute( [ 'id' => $account_id ] );
        $insert = $connection->prepare( 'INSERT INTO HRS_ROLE_AKSES_FITUR (ROLE_AKSES_ID, FITUR_KEY, DIIZINKAN) VALUES (:id, :feature, 1)' );
        foreach ( $features as $feature ) {
            $insert->execute( [ 'id' => $account_id, 'feature' => $feature ] );
        }
    }

    /**
     * Update non-secret identity fields for one HR account.
     *
     * @return array{success: bool, error?: string}
     */
    /**
     * Update HR administrator email in Oracle HRS_ROLE_AKSES.
     *
     * @param string $account_id
     * @param string $email
     * @return array{success: bool, error?: string}
     */
    public function update_hr_email( string $account_id, string $email ): array {
        $account_id = trim( (string) $account_id );
        $email      = strtolower( trim( (string) $email ) );

        if ( ! ctype_digit( $account_id ) || '0' === $account_id || ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
            return [ 'success' => false, 'error' => 'invalid_email' ];
        }

        try {
            $connection = $this->get_connection();

            // Check if another account in HRS_ROLE_AKSES already uses this email
            $duplicate = $connection->prepare(
                'SELECT COUNT(*) FROM hrs_role_akses WHERE LOWER(email) = :email AND role_akses_id <> :account_id'
            );
            $duplicate->execute( [ 'email' => $email, 'account_id' => $account_id ] );
            if ( 0 < (int) $duplicate->fetchColumn() ) {
                return [ 'success' => false, 'error' => 'duplicate_email' ];
            }

            // Update email
            $update = $connection->prepare(
                'UPDATE hrs_role_akses SET email = :email WHERE role_akses_id = :account_id'
            );
            $update->execute( [ 'email' => $email, 'account_id' => $account_id ] );

            // If username is empty or contains an email address, keep it in sync with the new email
            $check = $connection->prepare(
                'SELECT username FROM hrs_role_akses WHERE role_akses_id = :account_id'
            );
            $check->execute( [ 'account_id' => $account_id ] );
            $curr_user = $check->fetchColumn();
            if ( false !== $curr_user && ( null === $curr_user || '' === trim( (string) $curr_user ) || false !== strpos( (string) $curr_user, '@' ) ) ) {
                $upd_user = $connection->prepare(
                    'UPDATE hrs_role_akses SET username = :username WHERE role_akses_id = :account_id'
                );
                $upd_user->execute( [ 'username' => $email, 'account_id' => $account_id ] );
            }

            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'HR Oracle email update failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    public function update_hr_profile( string $account_id, string $username, string $email ): array {
        $account_id = trim( (string) $account_id );
        $username   = trim( (string) $username );
        $email      = strtolower( trim( (string) $email ) );

        if ( ! ctype_digit( $account_id ) || '0' === $account_id || ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
            return [ 'success' => false, 'error' => 'invalid_profile_data' ];
        }

        if ( '' === $username ) {
            $username = $email;
        }

        try {
            $connection = $this->get_connection();
            $duplicate = $connection->prepare(
                'SELECT COUNT(*) FROM hrs_role_akses WHERE (LOWER(username) = :username OR LOWER(email) = :email) AND role_akses_id <> :account_id'
            );
            $duplicate->execute( [ 'username' => strtolower( $username ), 'email' => $email, 'account_id' => $account_id ] );
            if ( 0 < (int) $duplicate->fetchColumn() ) {
                return [ 'success' => false, 'error' => 'duplicate_account' ];
            }
            $update = $connection->prepare(
                'UPDATE hrs_role_akses SET username = :username, email = :email WHERE role_akses_id = :account_id'
            );
            $update->execute( [ 'username' => $username, 'email' => $email, 'account_id' => $account_id ] );
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'HR Oracle profile update failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Retrieve current HR profile details from Oracle HRS_ROLE_AKSES.
     *
     * @return array<string, mixed>|null
     */
    public function get_hr_profile( string $account_id ): ?array {
        if ( ! ctype_digit( $account_id ) || '0' === $account_id ) {
            return null;
        }
        try {
            $statement = $this->get_connection()->prepare(
                'SELECT role_akses_id AS "id", username AS "username", email AS "email", status_akun AS "status" FROM hrs_role_akses WHERE role_akses_id = :account_id'
            );
            $statement->execute( [ 'account_id' => $account_id ] );
            $row = $statement->fetch( PDO::FETCH_ASSOC );
            return $row ?: null;
        } catch ( PDOException | RuntimeException $exception ) {
            return null;
        }
    }

    /**
     * Verify a portal password without changing it.
     *
     * @return array{success: bool, error?: string}
     */
    public function verify_portal_password( string $account_id, string $role, string $password ): array {
        if ( ! ctype_digit( $account_id ) || '0' === $account_id || '' === $password || ! in_array( $role, [ 'ADMIN_HR', 'KEPALA_DEPARTEMEN' ], true ) ) {
            return [ 'success' => false, 'error' => 'invalid_password_data' ];
        }
        try {
            $statement = $this->get_connection()->prepare(
                'SELECT kata_sandi FROM hrs_role_akses WHERE role_akses_id = :account_id AND peran = :role AND status_akun = :status'
            );
            $statement->execute( [ 'account_id' => $account_id, 'role' => $role, 'status' => 'ACTIVE' ] );
            return password_verify( $password, (string) $statement->fetchColumn() )
                ? [ 'success' => true ]
                : [ 'success' => false, 'error' => 'invalid_current_password' ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'Portal password verification failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Verify the current HR password and replace it with a new PHP password hash.
     *
     * @return array{success: bool, error?: string}
     */
    public function change_hr_password( string $account_id, string $current_password, string $new_password ): array {
        if ( ! ctype_digit( $account_id ) || '0' === $account_id || '' === $current_password || strlen( $new_password ) < 8 ) {
            return [ 'success' => false, 'error' => 'invalid_password_data' ];
        }

        try {
            $connection = $this->get_connection();
            $lookup = $connection->prepare(
                'SELECT kata_sandi FROM hrs_role_akses WHERE role_akses_id = :account_id'
            );
            $lookup->execute( [ 'account_id' => $account_id ] );
            $current_hash = $lookup->fetchColumn();
            if ( false === $current_hash || ! password_verify( $current_password, (string) $current_hash ) ) {
                return [ 'success' => false, 'error' => 'invalid_current_password' ];
            }

            $new_hash = password_hash( $new_password, PASSWORD_DEFAULT );
            if ( false === $new_hash ) {
                throw new RuntimeException( 'HR password could not be hashed.' );
            }

            $update = $connection->prepare(
                'UPDATE hrs_role_akses SET kata_sandi = :password_hash WHERE role_akses_id = :account_id'
            );
            $update->execute( [ 'password_hash' => $new_hash, 'account_id' => $account_id ] );

            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'HR Oracle password update failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Verify and replace a department account password.
     *
     * @return array{success: bool, error?: string}
     */
    public function change_department_password( string $account_id, string $current_password, string $new_password ): array {
        if ( ! ctype_digit( $account_id ) || '0' === $account_id || '' === $current_password || strlen( $new_password ) < 8 ) {
            return [ 'success' => false, 'error' => 'invalid_password_data' ];
        }

        try {
            $connection = $this->get_connection();
            $lookup = $connection->prepare(
                'SELECT kata_sandi FROM hrs_role_akses WHERE role_akses_id = :account_id AND peran = :role'
            );
            $lookup->execute( [ 'account_id' => $account_id, 'role' => 'KEPALA_DEPARTEMEN' ] );
            $current_hash = $lookup->fetchColumn();
            if ( false === $current_hash || ! password_verify( $current_password, (string) $current_hash ) ) {
                return [ 'success' => false, 'error' => 'invalid_current_password' ];
            }

            $new_hash = password_hash( $new_password, PASSWORD_DEFAULT );
            if ( false === $new_hash ) {
                throw new RuntimeException( 'Department password could not be hashed.' );
            }

            $update = $connection->prepare(
                'UPDATE hrs_role_akses SET kata_sandi = :password_hash WHERE role_akses_id = :account_id AND peran = :role'
            );
            $update->execute(
                [
                    'password_hash' => $new_hash,
                    'account_id'    => $account_id,
                    'role'          => 'KEPALA_DEPARTEMEN',
                ]
            );
            if ( 1 !== $update->rowCount() ) {
                return [ 'success' => false, 'error' => 'account_not_found' ];
            }

            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'Department Oracle password update failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Read the current Oracle status for a portal account.
     *
     * @return array{success: bool, status?: string, role?: string, department_id?: string, error?: string}
     */
    public function get_portal_account_status( string $account_type, string $account_id ): array {
        $role = 'hr' === $account_type ? 'ADMIN_HR' : ( 'user_department' === $account_type ? 'KEPALA_DEPARTEMEN' : '' );
        if ( '' === $role || ! ctype_digit( $account_id ) || '0' === $account_id ) {
            return [ 'success' => false, 'error' => 'invalid_account' ];
        }

        try {
            $statement = $this->get_connection()->prepare(
                'SELECT status_akun, peran, departemen_id FROM hrs_role_akses WHERE role_akses_id = :account_id AND peran = :role'
            );
            $statement->execute( [ 'account_id' => $account_id, 'role' => $role ] );
            $account = $statement->fetch( PDO::FETCH_ASSOC );
            if ( ! is_array( $account ) ) {
                return [ 'success' => false, 'error' => 'account_not_found' ];
            }

            if ( 'user_department' === $account_type && '' === (string) $account['DEPARTEMEN_ID'] ) {
                return [ 'success' => false, 'error' => 'invalid_account' ];
            }

            return [
                'success'       => true,
                'status'        => strtoupper( (string) $account['STATUS_AKUN'] ),
                'role'          => strtoupper( (string) $account['PERAN'] ),
                'department_id' => (string) ( $account['DEPARTEMEN_ID'] ?? '' ),
            ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'Portal Oracle account status lookup failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Replace an active HR password after validating a reset token in WordPress.
     *
     * @return array{success: bool, error?: string}
     */
    public function reset_hr_password( string $account_id, string $new_password ): array {
        if ( ! ctype_digit( $account_id ) || '0' === $account_id || strlen( $new_password ) < 8 ) {
            return [ 'success' => false, 'error' => 'invalid_password_data' ];
        }

        try {
            $password_hash = password_hash( $new_password, PASSWORD_DEFAULT );
            if ( false === $password_hash ) {
                throw new RuntimeException( 'HR reset password could not be hashed.' );
            }

            $statement = $this->get_connection()->prepare(
                'UPDATE hrs_role_akses SET kata_sandi = :password_hash WHERE role_akses_id = :account_id'
            );
            $statement->execute(
                [
                    'password_hash' => $password_hash,
                    'account_id'    => $account_id,
                ]
            );

            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'HR Oracle password reset failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Reset applicant password using a verified reset token.
     *
     * @return array{success: bool, error?: string}
     */
    public function reset_applicant_password( string $login_id, string $new_password ): array {
        if ( ! ctype_digit( $login_id ) || '0' === $login_id || strlen( $new_password ) < 8 ) {
            return [ 'success' => false, 'error' => 'invalid_password_data' ];
        }

        try {
            $password_hash = password_hash( $new_password, PASSWORD_BCRYPT );
            if ( false === $password_hash ) {
                throw new RuntimeException( 'Applicant reset password could not be hashed.' );
            }

            $statement = $this->get_connection()->prepare(
                'UPDATE HRS_PROFILE_KANDIDAT_LOGIN SET KATA_SANDI = :password_hash, UPDATED_AT = CURRENT_TIMESTAMP WHERE PROFILE_KANDIDAT_LOGIN = :login_id AND (STATUS_AKUN = \'ACTIVE\' OR STATUS_AKUN IS NULL)'
            );
            $statement->execute(
                [
                    'password_hash' => $password_hash,
                    'login_id'      => $login_id,
                ]
            );
            if ( 1 !== $statement->rowCount() ) {
                return [ 'success' => false, 'error' => 'account_not_found' ];
            }

            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'Applicant Oracle password reset failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * Return all published vacancies from Oracle.
     *
     * Load the active Oracle-backed application form.
     *
     * @return array{success: bool, sections?: array<int, array<string, mixed>>, error?: string}
     */
    public function get_application_form(): array {
        try {
            $connection = $this->get_connection();
            $section_statement = $connection->query(
                'SELECT BAGIAN_PENDAFTARAN_ID AS "id", NAMA_SECTION AS "title", DESKRIPSI AS "description", DISPLAY_ORDER AS "display_order" FROM HRS_BAGIAN_PENDAFTARAN WHERE IS_ACTIVE = 1 ORDER BY DISPLAY_ORDER, BAGIAN_PENDAFTARAN_ID'
            );
            $sections = [];
            $section_indexes = [];
            foreach ( $section_statement->fetchAll( PDO::FETCH_ASSOC ) as $row ) {
                $section_id = (string) $row['id'];
                $section_indexes[ $section_id ] = count( $sections );
                $sections[] = [
                    'id'          => $section_id,
                    'section_key' => '',
                    'title'       => (string) ( $row['title'] ?? '' ),
                    'description' => $this->oracle_lob_to_string( $row['description'] ?? '' ),
                    'questions'   => [],
                ];
            }

            $field_statement = $connection->query(
                'SELECT FIELD_ID AS "id", BAGIAN_PENDAFTARAN_ID AS "section_id", FIELD_KEY AS "key", FIELD_TITLE AS "title", FIELD_TYPE AS "type", IS_REQUIRED AS "required" FROM RECRUIT_FORM_FIELDS WHERE IS_ACTIVE = 1 ORDER BY BAGIAN_PENDAFTARAN_ID, DISPLAY_ORDER, FIELD_ID'
            );
            $fields = [];
            foreach ( $field_statement->fetchAll( PDO::FETCH_ASSOC ) as $row ) {
                $section_id = (string) $row['section_id'];
                if ( ! isset( $section_indexes[ $section_id ] ) ) {
                    throw new RuntimeException( 'An active application field has no active section.' );
                }

                $question = [
                    'id'       => (string) $row['id'],
                    'key'      => (string) $row['key'],
                    'title'    => (string) $row['title'],
                    'type'     => (string) $row['type'],
                    'required' => 1 === (int) $row['required'],
                    'options'  => [],
                ];
                $section_index = $section_indexes[ $section_id ];
                $question_index = count( $sections[ $section_index ]['questions'] );
                $sections[ $section_index ]['questions'][] = $question;
                $fields[ (string) $row['id'] ] = [ $section_index, $question_index ];
            }

            $option_statement = $connection->query(
                'SELECT o.FIELD_ID AS "field_id", o.OPTION_VALUE AS "value", o.OPTION_LABEL AS "label" FROM RECRUIT_FORM_OPTIONS o JOIN RECRUIT_FORM_FIELDS f ON f.FIELD_ID = o.FIELD_ID WHERE f.IS_ACTIVE = 1 ORDER BY o.FIELD_ID, o.DISPLAY_ORDER, o.OPTION_ID'
            );
            foreach ( $option_statement->fetchAll( PDO::FETCH_ASSOC ) as $row ) {
                $field_id = (string) $row['field_id'];
                if ( ! isset( $fields[ $field_id ] ) ) {
                    throw new RuntimeException( 'An application option has no active field.' );
                }
                [ $section_index, $question_index ] = $fields[ $field_id ];
                $sections[ $section_index ]['questions'][ $question_index ]['options'][] = [
                    'value' => (string) $row['value'],
                    'label' => (string) $row['label'],
                ];
            }

            return [ 'success' => true, 'sections' => $sections ];
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_oracle_failure( 'Application form read failed', $exception );
            return [ 'success' => false, 'error' => 'Form lamaran belum tersedia dari Oracle.' ];
        }
    }

    /**
     * Replace the active form configuration while preserving inactive records.
     *
     * @param array<int, array<string, mixed>> $sections
     * @return array{success: bool, error?: string}
     */
    public function save_application_form( array $sections ): array {
        $connection = null;
        try {
            if ( ! $sections ) {
                return [ 'success' => false, 'error' => 'Form harus memiliki sedikitnya satu section.' ];
            }

            $connection = $this->get_connection();
            $connection->beginTransaction();

            $existing_sections = [];
            foreach ( $connection->query( 'SELECT BAGIAN_PENDAFTARAN_ID FROM HRS_BAGIAN_PENDAFTARAN' )->fetchAll( PDO::FETCH_COLUMN ) as $id ) {
                $existing_sections[ (string) $id ] = true;
            }
            $existing_fields = [];
            $existing_field_keys = [];
            $existing_field_statement = $connection->query(
                'SELECT FIELD_ID, FIELD_KEY FROM RECRUIT_FORM_FIELDS'
            );
            foreach ( $existing_field_statement->fetchAll( PDO::FETCH_ASSOC ) as $row ) {
                $field_id = (string) $row['FIELD_ID'];
                $existing_fields[ $field_id ] = true;
                $existing_field_keys[ (string) $row['FIELD_KEY'] ] = $field_id;
            }
            $active_sections = array_map(
                'strval',
                $connection->query( 'SELECT BAGIAN_PENDAFTARAN_ID FROM HRS_BAGIAN_PENDAFTARAN WHERE IS_ACTIVE = 1' )->fetchAll( PDO::FETCH_COLUMN )
            );
            $active_fields = array_map(
                'strval',
                $connection->query( 'SELECT FIELD_ID FROM RECRUIT_FORM_FIELDS WHERE IS_ACTIVE = 1' )->fetchAll( PDO::FETCH_COLUMN )
            );

            $submitted_sections = [];
            $submitted_fields = [];
            foreach ( $sections as $section_index => $section ) {
                $section_id = trim( (string) ( $section['id'] ?? '' ) );
                if ( '' !== $section_id ) {
                    if ( ! ctype_digit( $section_id ) || ! isset( $existing_sections[ $section_id ] ) || isset( $submitted_sections[ $section_id ] ) ) {
                        throw new InvalidArgumentException( 'The submitted form contains an invalid section reference.' );
                    }
                    $section_statement = $connection->prepare(
                        'UPDATE HRS_BAGIAN_PENDAFTARAN SET NAMA_SECTION = :title, DESKRIPSI = :description, DISPLAY_ORDER = :display_order, IS_ACTIVE = 1 WHERE BAGIAN_PENDAFTARAN_ID = :section_id'
                    );
                    $section_statement->execute(
                        [
                            'title'        => $section['title'],
                            'description'  => $section['description'],
                            'display_order' => $section_index + 1,
                            'section_id'   => $section_id,
                        ]
                    );
                } else {
                    $section_statement = $connection->prepare(
                        'INSERT INTO HRS_BAGIAN_PENDAFTARAN (NAMA_SECTION, DESKRIPSI, DISPLAY_ORDER, IS_ACTIVE) VALUES (:title, :description, :display_order, 1) RETURNING BAGIAN_PENDAFTARAN_ID INTO :section_id'
                    );
                    $new_section_id = 0;
                    $section_statement->bindValue( ':title', $section['title'] );
                    $section_statement->bindValue( ':description', $section['description'] );
                    $section_statement->bindValue( ':display_order', $section_index + 1, PDO::PARAM_INT );
                    $section_statement->bindParam( ':section_id', $new_section_id, PDO::PARAM_INT | PDO::PARAM_INPUT_OUTPUT, 40 );
                    $section_statement->execute();
                    if ( 0 >= (int) $new_section_id ) {
                        throw new RuntimeException( 'The new application section could not be retrieved.' );
                    }
                    $section_id = (string) $new_section_id;
                    $existing_sections[ $section_id ] = true;
                }

                $submitted_sections[ $section_id ] = true;
                foreach ( $section['questions'] as $question_index => $question ) {
                    $field_id = trim( (string) ( $question['id'] ?? '' ) );
                    $field_key = (string) $question['key'];
                    if ( '' !== $field_id ) {
                        if ( ! ctype_digit( $field_id ) || ! isset( $existing_fields[ $field_id ] ) || isset( $submitted_fields[ $field_id ] ) ) {
                            throw new InvalidArgumentException( 'The submitted form contains an invalid field reference.' );
                        }
                        $field_statement = $connection->prepare(
                            'UPDATE RECRUIT_FORM_FIELDS SET BAGIAN_PENDAFTARAN_ID = :section_id, FIELD_KEY = :field_key, FIELD_TITLE = :field_title, FIELD_TYPE = :field_type, IS_REQUIRED = :is_required, DISPLAY_ORDER = :display_order, IS_ACTIVE = 1, UPDATED_AT = CURRENT_TIMESTAMP WHERE FIELD_ID = :field_id'
                        );
                        $field_statement->execute(
                            [
                                'section_id'   => $section_id,
                                'field_key'    => $field_key,
                                'field_title'  => $question['title'],
                                'field_type'   => $question['type'],
                                'is_required'  => $question['required'] ? 1 : 0,
                                'display_order' => $question_index + 1,
                                'field_id'     => $field_id,
                            ]
                        );
                    } elseif ( isset( $existing_field_keys[ $field_key ] ) ) {
                        $field_id = $existing_field_keys[ $field_key ];
                        $field_statement = $connection->prepare(
                            'UPDATE RECRUIT_FORM_FIELDS SET BAGIAN_PENDAFTARAN_ID = :section_id, FIELD_TITLE = :field_title, FIELD_TYPE = :field_type, IS_REQUIRED = :is_required, DISPLAY_ORDER = :display_order, IS_ACTIVE = 1, UPDATED_AT = CURRENT_TIMESTAMP WHERE FIELD_ID = :field_id'
                        );
                        $field_statement->execute(
                            [
                                'section_id'   => $section_id,
                                'field_title'  => $question['title'],
                                'field_type'   => $question['type'],
                                'is_required'  => $question['required'] ? 1 : 0,
                                'display_order' => $question_index + 1,
                                'field_id'     => $field_id,
                            ]
                        );
                    } else {
                        $field_statement = $connection->prepare(
                            'INSERT INTO RECRUIT_FORM_FIELDS (BAGIAN_PENDAFTARAN_ID, FIELD_KEY, FIELD_TITLE, FIELD_TYPE, IS_REQUIRED, DISPLAY_ORDER, IS_ACTIVE) VALUES (:section_id, :field_key, :field_title, :field_type, :is_required, :display_order, 1)'
                        );
                        $field_statement->execute(
                            [
                                'section_id'   => $section_id,
                                'field_key'    => $field_key,
                                'field_title'  => $question['title'],
                                'field_type'   => $question['type'],
                                'is_required'  => $question['required'] ? 1 : 0,
                                'display_order' => $question_index + 1,
                            ]
                        );
                        $field_id_statement = $connection->prepare(
                            'SELECT FIELD_ID FROM RECRUIT_FORM_FIELDS WHERE FIELD_KEY = :field_key'
                        );
                        $field_id_statement->execute( [ 'field_key' => $field_key ] );
                        $field_id = (string) $field_id_statement->fetchColumn();
                        if ( '' === $field_id ) {
                            throw new RuntimeException( 'The new application field could not be retrieved.' );
                        }
                        $existing_fields[ $field_id ] = true;
                        $existing_field_keys[ $field_key ] = $field_id;
                    }

                    $submitted_fields[ $field_id ] = true;
                    $delete_options = $connection->prepare( 'DELETE FROM RECRUIT_FORM_OPTIONS WHERE FIELD_ID = :field_id' );
                    $delete_options->execute( [ 'field_id' => $field_id ] );
                    foreach ( $question['options'] as $option_index => $option ) {
                        $option_statement = $connection->prepare(
                            'INSERT INTO RECRUIT_FORM_OPTIONS (FIELD_ID, OPTION_VALUE, OPTION_LABEL, DISPLAY_ORDER) VALUES (:field_id, :option_value, :option_label, :display_order)'
                        );
                        $option_statement->execute(
                            [
                                'field_id'      => $field_id,
                                'option_value'  => $option['value'],
                                'option_label'  => $option['label'],
                                'display_order' => $option_index + 1,
                            ]
                        );
                    }
                }
            }

            foreach ( $active_fields as $field_id ) {
                if ( ! isset( $submitted_fields[ $field_id ] ) ) {
                    $statement = $connection->prepare(
                        'UPDATE RECRUIT_FORM_FIELDS SET IS_ACTIVE = 0, UPDATED_AT = CURRENT_TIMESTAMP WHERE FIELD_ID = :field_id'
                    );
                    $statement->execute( [ 'field_id' => $field_id ] );
                }
            }
            foreach ( $active_sections as $section_id ) {
                if ( ! isset( $submitted_sections[ $section_id ] ) ) {
                    $statement = $connection->prepare(
                        'UPDATE HRS_BAGIAN_PENDAFTARAN SET IS_ACTIVE = 0 WHERE BAGIAN_PENDAFTARAN_ID = :section_id'
                    );
                    $statement->execute( [ 'section_id' => $section_id ] );
                }
            }

            $connection->commit();
            return [ 'success' => true ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => 'Data form tidak valid. Muat ulang halaman lalu coba lagi.' ];        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Application form save failed', $exception );
            return [ 'success' => false, 'error' => 'Form lamaran gagal disimpan ke Oracle.' ];
        }
    }

    /**
     * Save an application and all of its dynamic answers atomically.
     *
     * @param array<string, mixed> $submission
     * @return array{success: bool, application_id?: string, application_token?: string, already_submitted?: bool, error?: string}
     */
    public function save_application_submission( array $submission ): array {
        $connection = null;
        $profile_service = null;
        $stored_documents = [];
        try {
            $candidate_login_id = (string) ( $submission['candidate_login_id'] ?? '' );
            $vacancy_id = (string) ( $submission['vacancy_source_id'] ?? '' );
            if ( ! ctype_digit( $candidate_login_id ) || '0' === $candidate_login_id || ! ctype_digit( $vacancy_id ) || '0' === $vacancy_id ) {
                throw new InvalidArgumentException( 'Candidate or Oracle vacancy identifier is invalid.' );
            }
            $wp_post_id = (int) $vacancy_id - self::WORDPRESS_VACANCY_ID_OFFSET;
            $wp_post = function_exists( 'get_post' ) && $wp_post_id > 0 ? get_post( $wp_post_id ) : null;
            if (
                ! $wp_post
                || 'daw_vacancy' !== $wp_post->post_type
                || ! recruitment_has_approved_vacancy_request( (int) $wp_post->ID )
            ) {
                throw new InvalidArgumentException( 'Vacancy has no approved department request.' );
            }

            $connection = $this->get_connection();
            $connection->beginTransaction();
            $candidate_check = $connection->prepare( 'SELECT PROFILE_KANDIDAT_LOGIN, KANDIDAT_ID FROM HRS_PROFILE_KANDIDAT_LOGIN WHERE PROFILE_KANDIDAT_LOGIN = :id AND (UPPER(TRIM(STATUS_AKUN)) = :status OR STATUS_AKUN IS NULL) FOR UPDATE' );
            $candidate_check->execute( [ 'id' => $candidate_login_id, 'status' => 'ACTIVE' ] );
            $candidate_row = $candidate_check->fetch( PDO::FETCH_ASSOC );
            if ( ! $candidate_row ) {
                throw new InvalidArgumentException( 'Applicant account is not active.' );
            }
            $profile_id = (string) ( $candidate_row['KANDIDAT_ID'] ?? '' );

            $duplicate_check = $connection->prepare(
                'SELECT LAMARAN_ID, APPLICATION_TOKEN FROM (SELECT LAMARAN_ID, APPLICATION_TOKEN FROM HRS_LAMARAN WHERE PROFILE_KANDIDAT_ID = :candidate_id AND DETAIL_LOWONGAN_ID = :vacancy_id ORDER BY LAMARAN_ID DESC) WHERE ROWNUM = 1'
            );
            $duplicate_check->execute( [ 'candidate_id' => $candidate_login_id, 'vacancy_id' => $vacancy_id ] );
            $existing_application = $duplicate_check->fetch( PDO::FETCH_ASSOC );
            if ( $existing_application ) {
                $connection->commit();
                return [
                    'success'          => true,
                    'application_id'    => (string) $existing_application['LAMARAN_ID'],
                    'application_token' => (string) $existing_application['APPLICATION_TOKEN'],
                    'already_submitted' => true,
                ];
            }

            // Ensure vacancy exists in Oracle HRS_DETAIL_INFO_LOWONGAN
            $vacancy_check = $connection->prepare(
                'SELECT DETAIL_LOWONGAN_ID AS "id", KOLOM_PENDAFTARAN_ID AS "column_id", JUMLAH_KEBUTUHAN AS "headcount"
                 FROM HRS_DETAIL_INFO_LOWONGAN
                 WHERE DETAIL_LOWONGAN_ID = :vacancy_id
                 FOR UPDATE'
            );
            $vacancy_check->execute( [ 'vacancy_id' => $vacancy_id ] );
            $oracle_vacancy = $vacancy_check->fetch( PDO::FETCH_ASSOC );
            $has_oracle_vacancy = is_array( $oracle_vacancy );
            if ( '1' === (string) get_post_meta( $wp_post->ID, '_daw_vacancy_filled', true ) ) {
                throw new InvalidArgumentException( 'Vacancy headcount has already been filled.' );
            }
            $wp_department_id = '';
            $wp_dept = '';
            if ( ! $has_oracle_vacancy ) {
                $wp_department_id = (string) get_post_meta( $wp_post->ID, '_daw_department_id', true );
                if ( ! ctype_digit( $wp_department_id ) || '0' === $wp_department_id ) {
                    throw new InvalidArgumentException( 'Vacancy department is invalid.' );
                }
                $department_check = $connection->prepare(
                    'SELECT nama_departemen FROM HRS_DEPARTEMEN WHERE departemen_id = :department_id AND (status_departemen IS NULL OR status_departemen = 1)'
                );
                $department_check->execute( [ 'department_id' => $wp_department_id ] );
                $department_name = $department_check->fetchColumn();
                if ( false === $department_name ) {
                    throw new InvalidArgumentException( 'Vacancy department is invalid.' );
                }
                $wp_dept = (string) $department_name;
            }
            if ( ! $has_oracle_vacancy && '' === $wp_dept ) {
                throw new InvalidArgumentException( 'Vacancy department is invalid.' );
            }

            if ( ! $has_oracle_vacancy ) {
                $wp_title = (string) ( $submission['vacancy_title'] ?? 'Lowongan' );
                $wp_dealer = '';
                $wp_loc = '';
                $wp_type = '';
                $wp_desc = '';
                $wp_deadline = null;
                $wp_headcount = 0;
                $wp_title = get_the_title( $wp_post ) ?: $wp_title;
                $wp_desc = $wp_post->post_content ?: '';
                $wp_dealer = (string) get_post_meta( $wp_post->ID, '_daw_dealer', true );
                $wp_loc = (string) get_post_meta( $wp_post->ID, '_daw_location', true );
                $wp_type = (string) get_post_meta( $wp_post->ID, '_daw_type', true );
                $wp_deadline = (string) get_post_meta( $wp_post->ID, '_daw_deadline', true );
                $wp_headcount = filter_var( get_post_meta( $wp_post->ID, '_daw_headcount', true ), FILTER_VALIDATE_INT );
                if ( ! is_int( $wp_headcount ) || 1 > $wp_headcount ) {
                    throw new InvalidArgumentException( 'Vacancy headcount is not configured.' );
                }

                $kolom_check = $connection->prepare( 'SELECT KOLOM_PENDAFTARAN_ID FROM HRS_KOLOM_LANDING_PENDAFTARAN WHERE KOLOM_PENDAFTARAN_ID = :kolom_id' );
                $kolom_check->execute( [ 'kolom_id' => $vacancy_id ] );
                if ( false === $kolom_check->fetchColumn() ) {
                    $ins_kolom = $connection->prepare(
                        'INSERT INTO HRS_KOLOM_LANDING_PENDAFTARAN (KOLOM_PENDAFTARAN_ID, JUDUL_PEKERJAAN, NAMA_DEALER, STATUS_KOLOM, DIPOSTING_PADA) VALUES (:kolom_id, :title, :dealer, 1, CURRENT_DATE)'
                    );
                    $ins_kolom->execute( [
                        'kolom_id' => $vacancy_id,
                        'title'    => substr( $wp_title, 0, 1000 ),
                        'dealer'   => substr( $wp_dealer, 0, 400 ),
                    ] );
                }

                $deadline_val = ( ! empty( $wp_deadline ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $wp_deadline ) ) ? $wp_deadline : null;
                $ins_detail = $connection->prepare(
                    'INSERT INTO HRS_DETAIL_INFO_LOWONGAN (DETAIL_LOWONGAN_ID, KOLOM_PENDAFTARAN_ID, JUDUL_PEKERJAAN, DESKRIPSI_PEKERJAAN, LOKASI_PENEMPATAN, DEPARTEMENT_ID, NAMA_DEPARTEMENT, KATEGORI_KJ, JUMLAH_KEBUTUHAN, BATAS_LAMARAN, REQUEST_AT) VALUES (:detail_id, :kolom_id, :title, :description, :location, :department_id, :department, :job_type, :headcount, CASE WHEN :deadline IS NULL THEN NULL ELSE TO_DATE(:deadline_val, \'YYYY-MM-DD\') END, CURRENT_TIMESTAMP)'
                );
                $ins_detail->execute( [
                    'detail_id'    => $vacancy_id,
                    'kolom_id'     => $vacancy_id,
                    'title'        => substr( $wp_title, 0, 1000 ),
                    'description'  => $wp_desc,
                    'location'     => substr( $wp_loc ?: $wp_dealer, 0, 1000 ),
                    'department_id' => $wp_department_id,
                    'department'    => substr( $wp_dept, 0, 1000 ),
                    'job_type'      => substr( $wp_type, 0, 1000 ),
                    'headcount'     => $wp_headcount,
                    'deadline'      => $deadline_val,
                    'deadline_val'  => $deadline_val,
                ] );
                $oracle_vacancy = [
                    'id' => $vacancy_id,
                    'column_id' => $vacancy_id,
                    'headcount' => $wp_headcount,
                ];
            }

            $vacancy_headcount = filter_var( $oracle_vacancy['headcount'] ?? null, FILTER_VALIDATE_INT );
            if ( is_int( $vacancy_headcount ) && 1 <= $vacancy_headcount ) {
                $accepted_count = $connection->prepare(
                    'SELECT COUNT(*) FROM HRS_LAMARAN
                     WHERE DETAIL_LOWONGAN_ID = :vacancy_id
                       AND UPPER(TRIM(NVL(STATUS_AKHIR, STATUS_TERKINI))) IN (\'DITERIMA\', \'ACCEPTED\', \'LOLOS\')'
                );
                $accepted_count->execute( [ 'vacancy_id' => $vacancy_id ] );
                if ( (int) $accepted_count->fetchColumn() >= $vacancy_headcount ) {
                    $connection->rollBack();
                    $marked_filled = $this->mark_wordpress_vacancy_filled( $vacancy_id );
                    return [
                        'success' => false,
                        'error' => $marked_filled
                            ? 'Lowongan sudah menerima kandidat sesuai jumlah kebutuhan dan tidak menerima lamaran baru.'
                            : 'Kuota lowongan sudah terpenuhi, tetapi penutupan lowongan belum berhasil. Hubungi HR sebelum mencoba kembali.',
                    ];
                }
            }

            $token_column = $this->get_application_token_column_expression();
            if ( null === $token_column ) {
                throw new RuntimeException( 'Application token schema could not be verified.' );
            }
            $has_application_token = 'l.application_token' === $token_column;
            $application_token = '';
            if ( $has_application_token ) {
                try {
                    $application_random = bin2hex( random_bytes( 16 ) );
                } catch ( \Exception $exception ) {
                    throw new RuntimeException( 'A secure application token could not be generated.', 0, $exception );
                }
                $application_token = 'DAW-' . gmdate( 'Y' ) . '-' . strtoupper( $application_random );
            }
            $application_id = 0;
            $application_sql = $has_application_token
                ? 'INSERT INTO HRS_LAMARAN (PROFILE_KANDIDAT_ID, DETAIL_LOWONGAN_ID, APPLICATION_TOKEN, TANGGAL_MELAMAR, STATUS_TERKINI, STATUS_AKHIR, CREATED_AT, UPDATED_AT) VALUES (:candidate_id, :vacancy_id, :application_token, CURRENT_TIMESTAMP, :initial_status, NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) RETURNING LAMARAN_ID INTO :application_id'
                : 'INSERT INTO HRS_LAMARAN (PROFILE_KANDIDAT_ID, DETAIL_LOWONGAN_ID, TANGGAL_MELAMAR, STATUS_TERKINI, STATUS_AKHIR, CREATED_AT, UPDATED_AT) VALUES (:candidate_id, :vacancy_id, CURRENT_TIMESTAMP, :initial_status, NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) RETURNING LAMARAN_ID INTO :application_id';
            $application = $connection->prepare( $application_sql );
            $application->bindValue( ':candidate_id', $candidate_login_id );
            $application->bindValue( ':vacancy_id', $vacancy_id );
            if ( $has_application_token ) {
                $application->bindValue( ':application_token', $application_token );
            }
            $application->bindValue( ':initial_status', 'SUBMITTED' );
            $application->bindParam( ':application_id', $application_id, PDO::PARAM_INT | PDO::PARAM_INPUT_OUTPUT, 40 );
            $application->execute();
            if ( 1 !== $application->rowCount() || 0 >= (int) $application_id ) {
                throw new RuntimeException( 'The new application ID could not be retrieved.' );
            }

            // Sync answers into applicant's DATA_PROFIL in Oracle
            if ( '' !== $profile_id ) {
                $details_statement = $connection->prepare( 'SELECT DATA_PROFIL FROM HRS_PROFIL_KANDIDAT_DETAIL WHERE KANDIDAT_ID = :profile_id' );
                $details_statement->execute( [ 'profile_id' => $profile_id ] );
                $existing_raw = $details_statement->fetchColumn();
                $profile_details = $this->decode_applicant_profile_details( $existing_raw );

                if ( ! isset( $profile_details['application_answers'] ) || ! is_array( $profile_details['application_answers'] ) ) {
                    $profile_details['application_answers'] = [];
                }
                if ( ! isset( $profile_details['applications'] ) || ! is_array( $profile_details['applications'] ) ) {
                    $profile_details['applications'] = [];
                }

                $current_app_answers = [];
                foreach ( $submission['answers'] as $answer ) {
                    $k = (string) $answer['field_key'];
                    $v = $answer['value'] ?? ( isset( $answer['file']['name'] ) ? $answer['file']['name'] : '' );
                    $current_app_answers[ $k ] = [
                        'key'   => $k,
                        'title' => (string) $answer['field_title'],
                        'value' => $v,
                        'type'  => (string) $answer['field_type'],
                    ];
                    $profile_details['application_answers'][ $k ] = $v;
                }

                $profile_details['applications'][ $vacancy_id ] = [
                    'application_id'    => (string) $application_id,
                    'application_token' => $application_token,
                    'vacancy_id'        => $vacancy_id,
                    'vacancy_title'     => (string) ( $submission['vacancy_title'] ?? '' ),
                    'applied_at'        => function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' ),
                    'answers'           => $current_app_answers,
                ];
            }

            // Check if RECRUIT_FORM_SUBMISSIONS table exists in the schema
            $table_check = $connection->prepare( "SELECT COUNT(*) FROM USER_TABLES WHERE TABLE_NAME = 'RECRUIT_FORM_SUBMISSIONS'" );
            $table_check->execute();
            if ( 0 < (int) $table_check->fetchColumn() ) {
                $submission_token = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : sprintf( '%04x%04x-%04x-%04x-%04x-%04x%04x%04x', mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0x0fff ) | 0x4000, mt_rand( 0, 0x3fff ) | 0x8000, mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ) );
                $statement = $connection->prepare(
                    'INSERT INTO RECRUIT_FORM_SUBMISSIONS (SUBMISSION_TOKEN, LAMARAN_ID, APPLICANT_EMAIL, APPLICANT_NAME, SOURCE_VACANCY_ID, SOURCE_VACANCY_TITLE, PDP_ACCURACY, PDP_DATA, PDP_PLACEMENT) VALUES (:token, :application_id, :email, :name, :vacancy_id, :vacancy_title, 1, 1, 1)'
                );
                $statement->execute(
                    [
                        'token'         => $submission_token,
                        'application_id' => $application_id,
                        'email'         => $submission['applicant_email'],
                        'name'          => $submission['applicant_name'],
                        'vacancy_id'    => $submission['vacancy_source_id'],
                        'vacancy_title' => $submission['vacancy_title'],
                    ]
                );

                $id_statement = $connection->prepare(
                    'SELECT SUBMISSION_ID FROM RECRUIT_FORM_SUBMISSIONS WHERE SUBMISSION_TOKEN = :token'
                );
                $id_statement->execute( [ 'token' => $submission_token ] );
                $submission_id = (string) $id_statement->fetchColumn();

                if ( '' !== $submission_id ) {
                    $answer_statement = $connection->prepare(
                        'INSERT INTO RECRUIT_FORM_ANSWERS (SUBMISSION_ID, FIELD_ID, FIELD_KEY, FIELD_TITLE, FIELD_TYPE, ANSWER_VALUE, FILE_NAME, FILE_MIME_TYPE, FILE_SIZE, FILE_CONTENT) VALUES (:submission_id, :field_id, :field_key, :field_title, :field_type, :answer_value, :file_name, :file_mime_type, :file_size, :file_content)'
                    );
                    foreach ( $submission['answers'] as $answer ) {
                        $file = $answer['file'] ?? null;
                        $file_stream = null;
                        if ( is_array( $file ) && ! empty( $file['tmp_name'] ) && is_readable( $file['tmp_name'] ) ) {
                            $file_stream = fopen( $file['tmp_name'], 'rb' );
                        }

                        $answer_statement->bindValue( ':submission_id', $submission_id );
                        $answer_statement->bindValue( ':field_id', (string) ( $answer['field_id'] ?? '0' ) );
                        $answer_statement->bindValue( ':field_key', $answer['field_key'] );
                        $answer_statement->bindValue( ':field_title', $answer['field_title'] );
                        $answer_statement->bindValue( ':field_type', $answer['field_type'] );
                        $answer_statement->bindValue(
                            ':answer_value',
                            is_string( $answer['value'] ?? null ) ? $answer['value'] : null,
                            is_string( $answer['value'] ?? null ) ? PDO::PARAM_STR : PDO::PARAM_NULL
                        );
                        $answer_statement->bindValue( ':file_name', is_array( $file ) ? ( $file['name'] ?? null ) : null );
                        $answer_statement->bindValue( ':file_mime_type', is_array( $file ) ? ( $file['mime_type'] ?? null ) : null );
                        $answer_statement->bindValue( ':file_size', is_array( $file ) ? ( $file['size'] ?? null ) : null );
                        $answer_statement->bindValue(
                            ':file_content',
                            $file_stream,
                            is_resource( $file_stream ) ? PDO::PARAM_LOB : PDO::PARAM_NULL
                        );
                        try {
                            $answer_statement->execute();
                        } finally {
                            if ( is_resource( $file_stream ) ) {
                                fclose( $file_stream );
                            }
                        }
                    }
                }
            }

            if ( '' !== $profile_id ) {
                foreach ( $submission['answers'] as $answer ) {
                    $file = $answer['file'] ?? null;
                    if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! empty( $file['reused_profile_document'] ) ) {
                        continue;
                    }

                    $field_key = (string) ( $answer['field_key'] ?? '' );
                    $doc_key = [
                        'foto_terkini' => 'profile_photo',
                        'cv_resume'    => 'resume',
                        'portofolio'   => 'portfolio',
                    ][ $field_key ] ?? null;
                    if ( null === $doc_key ) {
                        continue;
                    }
                    if ( ! class_exists( 'Recruitment_Applicant_Profile' ) ) {
                        throw new RuntimeException( 'Applicant document storage is unavailable.' );
                    }
                    if ( null === $profile_service ) {
                        $profile_service = new Recruitment_Applicant_Profile();
                    }

                    $stored_doc = $profile_service->store_uploaded_document( $file, $doc_key );
                    if ( null === $stored_doc ) {
                        throw new RuntimeException( 'Applicant document could not be stored.' );
                    }
                    $stored_documents[] = $stored_doc;
                    if ( ! isset( $profile_details['documents'] ) || ! is_array( $profile_details['documents'] ) ) {
                        $profile_details['documents'] = [];
                    }
                    $profile_details['documents'][ $doc_key ] = $stored_doc;
                }

                $this->save_applicant_profile_details( $connection, $profile_id, $profile_details );
            }

            $history = $connection->prepare(
                'INSERT INTO HRS_RIWAYAT_STATUS_PELAMAR (LAMARAN_ID, TAHAP_SELEKSI, STATUS_SELEKSI, TANGGAL_STATUS, KETERANGAN_PELAMAR) VALUES (:application_id, :stage, :status, CURRENT_TIMESTAMP, :note)'
            );
            $history->execute(
                [
                    'application_id' => $application_id,
                    'stage'          => 'ADMINISTRASI',
                    'status'         => 'SUBMITTED',
                    'note'           => 'Lamaran berhasil diterima dan menunggu pemeriksaan HR.',
                ]
            );

            $connection->commit();
            return [ 'success' => true, 'application_id' => (string) $application_id, 'application_token' => $application_token ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            if ( $profile_service instanceof Recruitment_Applicant_Profile ) {
                $profile_service->delete_documents( $stored_documents );
            }
            $message = 'Lowongan tidak tersedia atau akun pelamar tidak aktif.';
            $message = [
                'Candidate or Oracle vacancy identifier is invalid.' => 'Data lowongan atau sesi akun tidak valid. Muat ulang halaman dan coba kembali.',
                'Applicant account is not active.' => 'Akun pelamar sedang tidak aktif. Keluar lalu masuk kembali, atau hubungi HR.',
                'Applicant has already applied to this vacancy.' => 'Anda sudah pernah melamar lowongan ini.',
                'Vacancy has no approved department request.' => 'Lowongan tidak memiliki request FPTK yang disetujui dan tidak dapat dilamar.',
                'Vacancy department is invalid.' => 'Lowongan belum memiliki departemen Oracle yang valid. Hubungi HR untuk memperbarui data lowongan.',
                'Vacancy headcount is not configured.' => 'Jumlah kebutuhan lowongan belum diatur. Hubungi HR sebelum mengirim lamaran.',
                'Vacancy headcount has already been filled.' => 'Lowongan sudah menerima kandidat sesuai jumlah kebutuhan dan tidak menerima lamaran baru.',
            ][ $exception->getMessage() ] ?? $message;
            return [ 'success' => false, 'error' => $message ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            if ( $profile_service instanceof Recruitment_Applicant_Profile ) {
                $profile_service->delete_documents( $stored_documents );
            }
            $this->log_oracle_failure( 'Application submission save failed', $exception );
            return [ 'success' => false, 'error' => 'Data lamaran gagal disimpan. Silakan coba lagi.' ];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_vacancies(): array {
        return $this->fetch_all(
            'SELECT d.detail_lowongan_id AS "id", d.judul_pekerjaan AS "title", NVL(d.lokasi_penempatan, k.nama_dealer) AS "location", k.nama_dealer AS "dealer", d.kategori_kj AS "job_type", d.deskripsi_pekerjaan AS "description", d.pendidikan_minimum AS "education", TO_CHAR(d.batas_lamaran, \'YYYY-MM-DD\') AS "deadline", NVL(d.nama_departement, k.nama_departemen) AS "department", TO_CHAR(d.request_at, \'YYYY-MM-DD\') AS "posted_at" FROM HRS_DETAIL_INFO_LOWONGAN d JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id WHERE k.status_kolom = :status AND (d.batas_lamaran IS NULL OR d.batas_lamaran >= CURRENT_DATE) AND (d.jumlah_kebutuhan IS NULL OR (SELECT COUNT(*) FROM HRS_LAMARAN l WHERE l.detail_lowongan_id = d.detail_lowongan_id AND UPPER(TRIM(NVL(l.status_akhir, l.status_terkini))) IN (\'DITERIMA\', \'ACCEPTED\', \'LOLOS\')) < d.jumlah_kebutuhan) ORDER BY d.detail_lowongan_id DESC',
            [ 'status' => 1 ]
        );
    }

    /**
     * Synchronize a WordPress vacancy's headcount with its Oracle application record, if created.
     *
     * @return array{success: bool, error?: string, warning?: string}
     */
    public function sync_wordpress_vacancy_headcount( int $post_id, int $headcount ): array {
        if ( $post_id < 1 || $headcount < 1 ) {
            return [ 'success' => false, 'error' => 'Jumlah kebutuhan harus berupa bilangan bulat positif.' ];
        }

        $vacancy_id = (string) ( self::WORDPRESS_VACANCY_ID_OFFSET + $post_id );
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $lookup = $connection->prepare(
                'SELECT KOLOM_PENDAFTARAN_ID
                 FROM HRS_DETAIL_INFO_LOWONGAN
                 WHERE DETAIL_LOWONGAN_ID = :vacancy_id
                 FOR UPDATE'
            );
            $lookup->execute( [ 'vacancy_id' => $vacancy_id ] );
            $column_id = $lookup->fetchColumn();
            if ( false === $column_id ) {
                $connection->commit();
                return [ 'success' => true ];
            }

            $accepted_count = $connection->prepare(
                'SELECT COUNT(*) FROM HRS_LAMARAN
                 WHERE DETAIL_LOWONGAN_ID = :vacancy_id
                   AND UPPER(TRIM(NVL(STATUS_AKHIR, STATUS_TERKINI))) IN (\'DITERIMA\', \'ACCEPTED\', \'LOLOS\')'
            );
            $accepted_count->execute( [ 'vacancy_id' => $vacancy_id ] );
            $accepted = (int) $accepted_count->fetchColumn();
            if ( $accepted > $headcount ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Jumlah kebutuhan tidak boleh lebih kecil dari jumlah kandidat yang sudah diterima.' ];
            }

            $update = $connection->prepare(
                'UPDATE HRS_DETAIL_INFO_LOWONGAN
                 SET JUMLAH_KEBUTUHAN = :headcount
                 WHERE DETAIL_LOWONGAN_ID = :vacancy_id'
            );
            $update->execute( [ 'headcount' => $headcount, 'vacancy_id' => $vacancy_id ] );
            if ( $accepted === $headcount ) {
                $column_lock = $connection->prepare(
                    'SELECT KOLOM_PENDAFTARAN_ID
                     FROM HRS_KOLOM_LANDING_PENDAFTARAN
                     WHERE KOLOM_PENDAFTARAN_ID = :column_id
                     FOR UPDATE'
                );
                $column_lock->execute( [ 'column_id' => (string) $column_id ] );
                if ( false === $column_lock->fetchColumn() ) {
                    throw new RuntimeException( 'The vacancy publication record was not found.' );
                }
                $close = $connection->prepare(
                    'UPDATE HRS_KOLOM_LANDING_PENDAFTARAN
                     SET STATUS_KOLOM = 0
                     WHERE KOLOM_PENDAFTARAN_ID = :column_id'
                );
                $close->execute( [ 'column_id' => (string) $column_id ] );
            }
            $connection->commit();

            if ( $accepted === $headcount && ! $this->mark_wordpress_vacancy_filled( $vacancy_id ) ) {
                return [
                    'success' => true,
                    'warning' => 'Jumlah kebutuhan tersimpan dan lowongan dihentikan di Oracle, tetapi status lowongan WordPress belum berhasil ditutup.',
                ];
            }
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'WordPress vacancy headcount synchronization failed', $exception );
            return [ 'success' => false, 'error' => 'Jumlah kebutuhan gagal disinkronkan ke Oracle.' ];
        }
    }

    private function mark_wordpress_vacancy_filled( string $vacancy_id ): bool {
        $post_id = (int) $vacancy_id - self::WORDPRESS_VACANCY_ID_OFFSET;
        if ( $post_id < 1 || ! function_exists( 'get_post' ) ) {
            return true;
        }
        $post = get_post( $post_id );
        if ( ! $post || 'daw_vacancy' !== $post->post_type ) {
            return true;
        }

        update_post_meta( $post_id, '_daw_vacancy_status', 'closed' );
        update_post_meta( $post_id, '_daw_vacancy_filled', '1' );
        $updated = wp_update_post( [ 'ID' => $post_id, 'post_status' => 'private' ], true );
        if ( is_wp_error( $updated ) || ! $updated ) {
            error_log( 'Filled recruitment vacancy could not be unpublished in WordPress: ' . ( is_wp_error( $updated ) ? $updated->get_error_message() : 'WordPress did not update the post.' ) );
        }

        return 'closed' === (string) get_post_meta( $post_id, '_daw_vacancy_status', true )
            && '1' === (string) get_post_meta( $post_id, '_daw_vacancy_filled', true );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_interview_schedules( string $interview_type, string $start_date, string $end_date ): array {
        $interview_type = strtoupper( trim( $interview_type ) );
        $this->last_error = null;
        if ( ! in_array( $interview_type, [ 'HR', 'USER' ], true ) || ! $this->is_valid_oracle_date( $start_date ) || ! $this->is_valid_oracle_date( $end_date ) ) {
            $this->last_error = 'Invalid interview schedule query.';
            return [];
        }
        if ( ! $this->has_interview_schedule_table() ) {
            return [];
        }
        if ( ! $this->has_interview_booking_table() ) {
            $this->last_error = 'HRS_INTERVIEW_BOOKING is unavailable; apply migration 019 before reading interview schedules.';
            return [];
        }
        $has_interviewer_column = $this->has_interview_schedule_interviewer_column();
        if ( $this->has_error() ) {
            return [];
        }

        $interviewer_expression = $has_interviewer_column ? 's.interviewer_name' : 'CAST(NULL AS VARCHAR2(100))';
        $result_table = 'HR' === $interview_type ? 'HRS_HASIL_WAWANCARA_HR' : 'HRS_HASIL_WAWANCARA_USER';
        $rows = $this->fetch_all(
            'SELECT s.schedule_id AS "id",
                    TO_CHAR(s.schedule_date, \'YYYY-MM-DD\') AS "schedule_date",
                    s.start_time AS "start_time",
                    s.end_time AS "end_time",
                    s.method AS "method",
                    s.platform AS "platform",
                    s.meeting_link AS "meeting_link",
                    s.location AS "location",
                    s.capacity AS "capacity",
                    ' . $interviewer_expression . ' AS "interviewer_name",
                    (SELECT COUNT(*) FROM HRS_INTERVIEW_BOOKING b
                     WHERE b.schedule_id = s.schedule_id AND b.booking_status = \'BOOKED\') AS "booked_count",
                    (SELECT COUNT(*) FROM HRS_INTERVIEW_BOOKING b
                     WHERE b.schedule_id = s.schedule_id
                       AND b.booking_status = \'BOOKED\'
                       AND NOT EXISTS (
                           SELECT 1 FROM ' . $result_table . ' r WHERE r.lamaran_id = b.lamaran_id
                       )) AS "pending_count"
             FROM HRS_INTERVIEW_SCHEDULE s
             WHERE s.interview_type = :interview_type
               AND s.schedule_date >= TO_DATE(:start_date, \'YYYY-MM-DD\')
               AND s.schedule_date < TO_DATE(:end_date, \'YYYY-MM-DD\')
             ORDER BY s.schedule_date, s.start_time, s.schedule_id',
            [
                'interview_type' => $interview_type,
                'start_date' => $start_date,
                'end_date' => $end_date,
            ]
        );
        foreach ( $rows as &$row ) {
            $booked_count = (int) ( $row['booked_count'] ?? 0 );
            $capacity = (int) ( $row['capacity'] ?? 0 );
            $row['is_complete'] = 0 < $booked_count && $booked_count >= $capacity && 0 === (int) ( $row['pending_count'] ?? 0 );
        }
        unset( $row );

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_interview_schedule_bookings( string $interview_type, string $start_date, string $end_date ): array {
        $interview_type = strtoupper( trim( $interview_type ) );
        $this->last_error = null;
        if ( ! in_array( $interview_type, [ 'HR', 'USER' ], true ) || ! $this->is_valid_oracle_date( $start_date ) || ! $this->is_valid_oracle_date( $end_date ) ) {
            $this->last_error = 'Invalid interview booking query.';
            return [];
        }
        if ( ! $this->has_interview_schedule_table() ) {
            return [];
        }
        if ( ! $this->has_interview_booking_table() ) {
            $this->last_error = 'HRS_INTERVIEW_BOOKING is unavailable; apply migration 019 before reading interview bookings.';
            return [];
        }
        $has_interviewer_column = $this->has_interview_schedule_interviewer_column();
        if ( $this->has_error() ) {
            return [];
        }

        $interviewer_expression = $has_interviewer_column ? 's.interviewer_name' : 'CAST(NULL AS VARCHAR2(100))';
        $result_table = 'HR' === $interview_type ? 'HRS_HASIL_WAWANCARA_HR' : 'HRS_HASIL_WAWANCARA_USER';
        $result_column = 'HR' === $interview_type ? 'status_hasil' : 'status_seleksi';
        return $this->fetch_all(
            'SELECT s.schedule_id AS "schedule_id",
                    b.lamaran_id AS "application_id",
                    NVL(p.nama_lengkap, p.nama_kandidat) AS "candidate_name",
                    r.' . $result_column . ' AS "result",
                    r.nama_pewawancara AS "result_interviewer",
                    ' . $interviewer_expression . ' AS "scheduled_interviewer",
                    hr.nama_departemen_tujuan AS "assigned_department",
                    assigned_account.username AS "department_account"
             FROM HRS_INTERVIEW_BOOKING b
             JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id
             JOIN HRS_LAMARAN l ON l.lamaran_id = b.lamaran_id
             LEFT JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
             LEFT JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id
             LEFT JOIN ' . $result_table . ' r ON r.lamaran_id = b.lamaran_id
             LEFT JOIN HRS_HASIL_WAWANCARA_HR hr ON hr.lamaran_id = b.lamaran_id
             LEFT JOIN HRS_ROLE_AKSES assigned_account ON assigned_account.role_akses_id = hr.role_akses_id
             WHERE b.interview_type = :interview_type
               AND b.booking_status = \'BOOKED\'
               AND s.schedule_date >= TO_DATE(:start_date, \'YYYY-MM-DD\')
               AND s.schedule_date < TO_DATE(:end_date, \'YYYY-MM-DD\')
             ORDER BY s.schedule_date, s.start_time, s.schedule_id, b.booked_at',
            [
                'interview_type' => $interview_type,
                'start_date' => $start_date,
                'end_date' => $end_date,
            ]
        );
    }

    /**
     * @param array<int, string> $dates
     * @param array<int, array<string, mixed>> $slots
     * @return array{success: bool, error?: string}
     */
    public function save_interview_schedules( string $interview_type, array $dates, array $slots ): array {
        $interview_type = strtoupper( trim( $interview_type ) );
        if ( ! in_array( $interview_type, [ 'HR', 'USER' ], true ) || empty( $dates ) || 31 < count( $dates ) || empty( $slots ) || 20 < count( $slots ) ) {
            return [ 'success' => false, 'error' => 'invalid_schedule_data' ];
        }

        foreach ( $dates as $date ) {
            if ( ! is_string( $date ) || ! $this->is_valid_oracle_date( $date ) ) {
                return [ 'success' => false, 'error' => 'invalid_schedule_data' ];
            }
        }
        $dates = array_values( array_unique( $dates ) );
        $schedule_timezone = wp_timezone();
        $schedule_now = new DateTimeImmutable( 'now', $schedule_timezone );
        foreach ( $dates as $date ) {
            if ( $date < $schedule_now->format( 'Y-m-d' ) ) {
                return [ 'success' => false, 'error' => 'past_schedule_archived' ];
            }
        }

        $normalized_slots = [];
        $seen_schedule_ids = [];
        foreach ( $slots as $slot ) {
            if ( ! is_array( $slot ) ) {
                return [ 'success' => false, 'error' => 'invalid_schedule_data' ];
            }
            foreach ( [ 'schedule_id', 'start', 'end', 'method', 'platform', 'meeting_link', 'location', 'interviewer_name' ] as $field ) {
                if ( isset( $slot[ $field ] ) && ! is_string( $slot[ $field ] ) && ! is_numeric( $slot[ $field ] ) ) {
                    return [ 'success' => false, 'error' => 'invalid_schedule_data' ];
                }
            }

            $schedule_id = filter_var( $slot['schedule_id'] ?? 0, FILTER_VALIDATE_INT );
            $start = trim( (string) ( $slot['start'] ?? '' ) );
            $end = trim( (string) ( $slot['end'] ?? '' ) );
            $method = strtoupper( trim( (string) ( $slot['method'] ?? '' ) ) );
            $platform = trim( (string) ( $slot['platform'] ?? '' ) );
            $meeting_link = trim( (string) ( $slot['meeting_link'] ?? '' ) );
            $location = trim( (string) ( $slot['location'] ?? '' ) );
            $interviewer_name = trim( (string) ( $slot['interviewer_name'] ?? '' ) );
            $capacity = filter_var( $slot['capacity'] ?? null, FILTER_VALIDATE_INT );
            $interviewer_length = function_exists( 'mb_strlen' ) ? mb_strlen( $interviewer_name, 'UTF-8' ) : strlen( $interviewer_name );
            if (
                false === $schedule_id
                || 0 > $schedule_id
                || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start )
                || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $end )
                || $start >= $end
                || ! in_array( $method, [ 'ONLINE', 'OFFLINE' ], true )
                || '' === $interviewer_name
                || 100 < $interviewer_length
                || false === $capacity
                || 1 > $capacity
                || 100 < $capacity
            ) {
                return [ 'success' => false, 'error' => 'invalid_schedule_data' ];
            }
            if ( 0 < $schedule_id ) {
                if ( isset( $seen_schedule_ids[ $schedule_id ] ) ) {
                    return [ 'success' => false, 'error' => 'invalid_schedule_data' ];
                }
                $seen_schedule_ids[ $schedule_id ] = true;
            }

            if ( 'ONLINE' === $method ) {
                if ( '' === $platform || 100 < strlen( $platform ) || ! filter_var( $meeting_link, FILTER_VALIDATE_URL ) || 500 < strlen( $meeting_link ) ) {
                    return [ 'success' => false, 'error' => 'invalid_schedule_data' ];
                }
                $location = '';
            } else {
                if ( '' === $location || 255 < strlen( $location ) ) {
                    return [ 'success' => false, 'error' => 'invalid_schedule_data' ];
                }
                $platform = '';
                $meeting_link = '';
            }

            foreach ( $normalized_slots as $existing_slot ) {
                if ( $start < $existing_slot['end'] && $end > $existing_slot['start'] ) {
                    return [ 'success' => false, 'error' => 'overlapping_slots' ];
                }
            }

            $normalized_slots[] = [
                'schedule_id' => 0 < $schedule_id ? $schedule_id : null,
                'start' => $start,
                'end' => $end,
                'method' => $method,
                'platform' => $platform,
                'meeting_link' => $meeting_link,
                'location' => $location,
                'interviewer_name' => $interviewer_name,
                'capacity' => $capacity,
            ];
        }
        foreach ( $dates as $date ) {
            if ( $date !== $schedule_now->format( 'Y-m-d' ) ) {
                continue;
            }
            foreach ( $normalized_slots as $slot ) {
                $slot_start = DateTimeImmutable::createFromFormat(
                    '!Y-m-d H:i',
                    $date . ' ' . $slot['start'],
                    $schedule_timezone
                );
                if ( $slot_start instanceof DateTimeImmutable && $slot_start <= $schedule_now ) {
                    return [ 'success' => false, 'error' => 'past_schedule_archived' ];
                }
            }
        }

        if ( ! $this->has_interview_schedule_table() || ! $this->has_interview_booking_table() ) {
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
        if ( ! $this->has_interview_schedule_interviewer_column() ) {
            return [ 'success' => false, 'error' => 'schedule_interviewer_schema_unavailable' ];
        }
        $has_existing_ids = (bool) array_filter(
            $normalized_slots,
            static fn ( array $slot ): bool => null !== $slot['schedule_id']
        );
        if ( $has_existing_ids && 1 !== count( $dates ) ) {
            return [ 'success' => false, 'error' => 'invalid_schedule_data' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $lock_schedules = $connection->prepare(
                'SELECT s.schedule_id, s.start_time, s.end_time, s.capacity
                 FROM HRS_INTERVIEW_SCHEDULE s
                 WHERE s.interview_type = :interview_type
                   AND s.schedule_date = TO_DATE(:schedule_date, \'YYYY-MM-DD\')
                 FOR UPDATE OF s.schedule_id'
            );
            $slot_booking_count = $connection->prepare(
                'SELECT COUNT(*) FROM HRS_INTERVIEW_BOOKING
                 WHERE schedule_id = :schedule_id AND booking_status = \'BOOKED\''
            );
            $delete = $connection->prepare( 'DELETE FROM HRS_INTERVIEW_SCHEDULE WHERE schedule_id = :schedule_id' );
            $update = $connection->prepare(
                'UPDATE HRS_INTERVIEW_SCHEDULE
                 SET START_TIME = :start_time, END_TIME = :end_time, METHOD = :method,
                     PLATFORM = :platform, MEETING_LINK = :meeting_link, LOCATION = :location,
                     CAPACITY = :capacity, INTERVIEWER_NAME = :interviewer_name
                 WHERE SCHEDULE_ID = :schedule_id'
            );
            $insert = $connection->prepare(
                'INSERT INTO HRS_INTERVIEW_SCHEDULE (INTERVIEW_TYPE, SCHEDULE_DATE, START_TIME, END_TIME, METHOD, PLATFORM, MEETING_LINK, LOCATION, CAPACITY, INTERVIEWER_NAME, CREATED_AT)
                 VALUES (:interview_type, TO_DATE(:schedule_date, \'YYYY-MM-DD\'), :start_time, :end_time, :method, :platform, :meeting_link, :location, :capacity, :interviewer_name, CURRENT_TIMESTAMP)'
            );
            foreach ( $dates as $date ) {
                $lock_schedules->execute( [ 'interview_type' => $interview_type, 'schedule_date' => $date ] );
                $current_slots = $lock_schedules->fetchAll( PDO::FETCH_ASSOC );
                $current_by_id = [];
                foreach ( $current_slots as $current_slot ) {
                    $current_by_id[ (int) $current_slot['SCHEDULE_ID'] ] = $current_slot;
                }

                $submitted_ids = [];
                foreach ( $normalized_slots as $slot ) {
                    if ( null !== $slot['schedule_id'] ) {
                        $submitted_ids[] = $slot['schedule_id'];
                    }
                }
                if ( ! $has_existing_ids && ! empty( $current_slots ) ) {
                    $connection->rollBack();
                    return [ 'success' => false, 'error' => 'schedule_already_exists' ];
                }

                foreach ( $current_slots as $current_slot ) {
                    $current_id = (int) $current_slot['SCHEDULE_ID'];
                    if ( in_array( $current_id, $submitted_ids, true ) ) {
                        continue;
                    }
                    $current_start = DateTimeImmutable::createFromFormat(
                        '!Y-m-d H:i',
                        $date . ' ' . trim( (string) $current_slot['START_TIME'] ),
                        $schedule_timezone
                    );
                    if ( $current_start instanceof DateTimeImmutable && $current_start <= $schedule_now ) {
                        continue;
                    }
                    $slot_booking_count->execute( [ 'schedule_id' => $current_id ] );
                    if ( 0 < (int) $slot_booking_count->fetchColumn() ) {
                        $connection->rollBack();
                        return [ 'success' => false, 'error' => 'booked_slot_cannot_remove' ];
                    }
                    $delete->execute( [ 'schedule_id' => $current_id ] );
                }

                foreach ( $normalized_slots as $slot ) {
                    $parameters = [
                        'start_time' => $slot['start'],
                        'end_time' => $slot['end'],
                        'method' => $slot['method'],
                        'platform' => '' !== $slot['platform'] ? $slot['platform'] : null,
                        'meeting_link' => '' !== $slot['meeting_link'] ? $slot['meeting_link'] : null,
                        'location' => '' !== $slot['location'] ? $slot['location'] : null,
                        'capacity' => $slot['capacity'],
                        'interviewer_name' => $slot['interviewer_name'],
                    ];
                    if ( null === $slot['schedule_id'] ) {
                        $insert->execute(
                            array_merge(
                                $parameters,
                                [
                                    'interview_type' => $interview_type,
                                    'schedule_date' => $date,
                                ]
                            )
                        );
                        continue;
                    }

                    $schedule_id = $slot['schedule_id'];
                    if ( ! isset( $current_by_id[ $schedule_id ] ) ) {
                        $connection->rollBack();
                        return [ 'success' => false, 'error' => 'invalid_schedule_data' ];
                    }
                    $current_slot = $current_by_id[ $schedule_id ];
                    $slot_booking_count->execute( [ 'schedule_id' => $schedule_id ] );
                    $booked_count = (int) $slot_booking_count->fetchColumn();
                    if (
                        0 < $booked_count
                        && ( $slot['start'] !== trim( (string) $current_slot['START_TIME'] ) || $slot['end'] !== trim( (string) $current_slot['END_TIME'] ) )
                    ) {
                        $connection->rollBack();
                        return [ 'success' => false, 'error' => 'booked_slot_time_locked' ];
                    }
                    if ( $slot['capacity'] < $booked_count ) {
                        $connection->rollBack();
                        return [ 'success' => false, 'error' => 'capacity_below_bookings' ];
                    }
                    $update->execute( array_merge( $parameters, [ 'schedule_id' => $schedule_id ] ) );
                }
            }
            $connection->commit();
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_error( 'Interview schedule save failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * @return array{success: bool, error?: string, message?: string}
     */
    public function delete_interview_schedule( string $interview_type, string $date ): array {
        $interview_type = strtoupper( trim( $interview_type ) );
        if ( ! in_array( $interview_type, [ 'HR', 'USER' ], true ) || ! $this->is_valid_oracle_date( $date ) ) {
            return [ 'success' => false, 'error' => 'invalid_schedule_data', 'message' => 'Parameter jadwal tidak valid.' ];
        }
        if ( ! $this->has_interview_schedule_table() || ! $this->has_interview_booking_table() ) {
            return [ 'success' => false, 'error' => 'service_unavailable', 'message' => 'Layanan database jadwal belum tersedia.' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();

            $lock_schedules = $connection->prepare(
                'SELECT schedule_id, start_time FROM HRS_INTERVIEW_SCHEDULE
                 WHERE interview_type = :interview_type
                   AND schedule_date = TO_DATE(:schedule_date, \'YYYY-MM-DD\')
                 FOR UPDATE OF schedule_id'
            );
            $lock_schedules->execute( [ 'interview_type' => $interview_type, 'schedule_date' => $date ] );
            $schedule_rows = $lock_schedules->fetchAll( PDO::FETCH_ASSOC );
            $schedule_ids = array_column( $schedule_rows, 'SCHEDULE_ID' );

            if ( empty( $schedule_ids ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'schedule_not_found', 'message' => 'Jadwal wawancara pada tanggal tersebut tidak ditemukan.' ];
            }

            $schedule_timezone = wp_timezone();
            $schedule_now = new DateTimeImmutable( 'now', $schedule_timezone );
            foreach ( $schedule_rows as $schedule_row ) {
                $slot_start = DateTimeImmutable::createFromFormat(
                    '!Y-m-d H:i',
                    $date . ' ' . trim( (string) $schedule_row['START_TIME'] ),
                    $schedule_timezone
                );
                if ( $slot_start instanceof DateTimeImmutable && $slot_start <= $schedule_now ) {
                    $connection->rollBack();
                    return [
                        'success' => false,
                        'error' => 'past_schedule_archived',
                        'message' => 'Jadwal yang sudah dimulai dipindahkan ke riwayat dan tidak dapat dihapus.',
                    ];
                }
            }

            $booking_query = $connection->prepare(
                'SELECT COUNT(*) FROM HRS_INTERVIEW_BOOKING b
                 JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id
                 WHERE s.interview_type = :interview_type
                   AND s.schedule_date = TO_DATE(:schedule_date, \'YYYY-MM-DD\')
                   AND b.booking_status = \'BOOKED\''
            );
            $booking_query->execute( [ 'interview_type' => $interview_type, 'schedule_date' => $date ] );
            $booking_count = (int) $booking_query->fetchColumn();

            if ( $booking_count > 0 ) {
                $connection->rollBack();
                return [
                    'success' => false,
                    'error' => 'booked_schedule_archived',
                    'message' => 'Jadwal yang memiliki riwayat booking tidak dapat dihapus.',
                ];
            }

            // Delete schedule records
            $delete_schedules = $connection->prepare(
                'DELETE FROM HRS_INTERVIEW_SCHEDULE
                 WHERE interview_type = :interview_type
                   AND schedule_date = TO_DATE(:schedule_date, \'YYYY-MM-DD\')'
            );
            $delete_schedules->execute( [ 'interview_type' => $interview_type, 'schedule_date' => $date ] );

            $connection->commit();
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_error( 'Interview schedule deletion failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable', 'message' => 'Jadwal gagal dihapus dari database Oracle.' ];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_applicant_interview_slots( string $login_id, string $application_id, string $interview_type, string $start_date, string $end_date, bool $include_booked_application = false ): array {
        $interview_type = strtoupper( trim( $interview_type ) );
        $this->last_error = null;
        if (
            ! ctype_digit( $login_id )
            || '0' === $login_id
            || ! ctype_digit( $application_id )
            || '0' === $application_id
            || ! in_array( $interview_type, [ 'HR', 'USER' ], true )
            || ! $this->is_valid_oracle_date( $start_date )
            || ! $this->is_valid_oracle_date( $end_date )
        ) {
            $this->last_error = 'Invalid interview booking query.';
            return [];
        }
        if ( ! $this->has_interview_schedule_table() || ! $this->has_interview_booking_table() ) {
            $this->last_error = 'Interview schedule or booking schema is unavailable; review migrations 018 and 019.';
            return [];
        }
        if ( 'HR' === $interview_type && ! $this->has_psychotest_candidate_score_columns() ) {
            $this->last_error = 'Application-specific psychotest results are unavailable.';
            return [];
        }
        $has_interviewer_column = $this->has_interview_schedule_interviewer_column();
        if ( $this->has_error() ) {
            return [];
        }

        $interviewer_expression = $has_interviewer_column ? 's.INTERVIEWER_NAME' : 'CAST(NULL AS VARCHAR2(100))';
        $required_status = 'HR' === $interview_type ? 'INTERVIEW_HR' : 'INTERVIEW_USER';
        $psychotest_eligibility_clause = 'HR' === $interview_type
            ? 'AND EXISTS (SELECT 1 FROM HRS_HASIL_TES_PSIKOLOGI h WHERE h.LAMARAN_ID = :psychotest_application_id AND h.DIKUMPULKAN_PADA IS NOT NULL)'
            : '';
        $parameters = [
            'interview_type' => $interview_type,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'application_id' => $application_id,
            'login_id' => $login_id,
            'required_status' => $required_status,
        ];
        if ( 'HR' === $interview_type ) {
            $parameters['psychotest_application_id'] = $application_id;
        }
        $booking_exclusion_clause = '';
        if ( ! $include_booked_application ) {
            $booking_exclusion_clause = 'AND NOT EXISTS (
                    SELECT 1 FROM HRS_INTERVIEW_BOOKING b
                    WHERE b.LAMARAN_ID = :booking_application_id
                      AND b.INTERVIEW_TYPE = :booking_type
                      AND b.BOOKING_STATUS = \'BOOKED\'
               )';
            $parameters['booking_application_id'] = $application_id;
            $parameters['booking_type'] = $interview_type;
        }
        $slots = $this->fetch_all(
            'SELECT s.SCHEDULE_ID AS "id",
                    TO_CHAR(s.SCHEDULE_DATE, \'YYYY-MM-DD\') AS "schedule_date",
                    s.START_TIME AS "start_time",
                    s.END_TIME AS "end_time",
                    s.METHOD AS "method",
                    s.PLATFORM AS "platform",
                    s.MEETING_LINK AS "meeting_link",
                    s.LOCATION AS "location",
                    ' . $interviewer_expression . ' AS "interviewer_name",
                    s.CAPACITY AS "capacity",
                    (SELECT COUNT(*) FROM HRS_INTERVIEW_BOOKING b WHERE b.SCHEDULE_ID = s.SCHEDULE_ID AND b.BOOKING_STATUS = \'BOOKED\') AS "booked_count",
                    (s.CAPACITY - (SELECT COUNT(*) FROM HRS_INTERVIEW_BOOKING b WHERE b.SCHEDULE_ID = s.SCHEDULE_ID AND b.BOOKING_STATUS = \'BOOKED\')) AS "remaining_capacity"
             FROM HRS_INTERVIEW_SCHEDULE s
             WHERE s.INTERVIEW_TYPE = :interview_type
               AND s.SCHEDULE_DATE >= TO_DATE(:start_date, \'YYYY-MM-DD\')
               AND s.SCHEDULE_DATE < TO_DATE(:end_date, \'YYYY-MM-DD\')
               AND s.SCHEDULE_DATE >= TRUNC(CURRENT_DATE)
               AND s.CAPACITY > (
                    SELECT COUNT(*) FROM HRS_INTERVIEW_BOOKING b
                    WHERE b.SCHEDULE_ID = s.SCHEDULE_ID AND b.BOOKING_STATUS = \'BOOKED\'
               )
               AND EXISTS (
                    SELECT 1 FROM HRS_LAMARAN l
                    WHERE l.LAMARAN_ID = :application_id
                      AND l.PROFILE_KANDIDAT_ID = :login_id
                      AND UPPER(TRIM(l.STATUS_TERKINI)) = :required_status
                      AND UPPER(TRIM(NVL(l.STATUS_AKHIR, \'-\'))) NOT IN (\'DITERIMA\', \'ACCEPTED\', \'DITOLAK\', \'REJECTED\')
                      ' . $psychotest_eligibility_clause . '
               )
               ' . $booking_exclusion_clause . '
             ORDER BY s.SCHEDULE_DATE, s.START_TIME, s.SCHEDULE_ID',
            $parameters
        );
        if ( $this->has_error() ) {
            return [];
        }

        $timezone = wp_timezone();
        $now = new DateTimeImmutable( 'now', $timezone );

        return array_values(
            array_filter(
                $slots,
                static function ( array $slot ) use ( $timezone, $now ): bool {
                    $start = DateTimeImmutable::createFromFormat(
                        '!Y-m-d H:i',
                        (string) ( $slot['schedule_date'] ?? '' ) . ' ' . substr( (string) ( $slot['start_time'] ?? '' ), 0, 5 ),
                        $timezone
                    );

                    return $start instanceof DateTimeImmutable && $start > $now;
                }
            )
        );
    }

    /** @return array<string, mixed>|null */
    public function get_applicant_interview_booking( string $login_id, string $application_id, string $interview_type ): ?array {
        $interview_type = strtoupper( trim( $interview_type ) );
        $this->last_error = null;
        if (
            ! ctype_digit( $login_id )
            || '0' === $login_id
            || ! ctype_digit( $application_id )
            || '0' === $application_id
            || ! in_array( $interview_type, [ 'HR', 'USER' ], true )
        ) {
            $this->last_error = 'Invalid interview booking lookup.';
            return null;
        }
        if ( ! $this->has_interview_schedule_table() || ! $this->has_interview_booking_table() ) {
            $this->last_error = 'Interview schedule or booking schema is unavailable; review migrations 018 and 019.';
            return null;
        }
        if ( 'HR' === $interview_type && ! $this->has_psychotest_candidate_score_columns() ) {
            $this->last_error = 'Application-specific psychotest results are unavailable.';
            return null;
        }
        $has_interviewer_column = $this->has_interview_schedule_interviewer_column();
        if ( $this->has_error() ) {
            return null;
        }

        $interviewer_expression = $has_interviewer_column ? 's.INTERVIEWER_NAME' : 'CAST(NULL AS VARCHAR2(100))';
        $psychotest_eligibility_clause = 'HR' === $interview_type
            ? 'AND EXISTS (SELECT 1 FROM HRS_HASIL_TES_PSIKOLOGI h WHERE h.LAMARAN_ID = :psychotest_application_id AND h.DIKUMPULKAN_PADA IS NOT NULL)'
            : '';
        $parameters = [
            'login_id' => $login_id,
            'application_id' => $application_id,
            'interview_type' => $interview_type,
        ];
        if ( 'HR' === $interview_type ) {
            $parameters['psychotest_application_id'] = $application_id;
        }
        $rows = $this->fetch_all(
            'SELECT s.SCHEDULE_ID AS "id",
                    TO_CHAR(s.SCHEDULE_DATE, \'YYYY-MM-DD\') AS "schedule_date",
                    s.START_TIME AS "start_time",
                    s.END_TIME AS "end_time",
                    s.METHOD AS "method",
                    s.PLATFORM AS "platform",
                    s.MEETING_LINK AS "meeting_link",
                    s.LOCATION AS "location",
                    ' . $interviewer_expression . ' AS "interviewer_name",
                    TO_CHAR(b.BOOKED_AT, \'YYYY-MM-DD\') AS "booking_date",
                    CASE WHEN TRUNC(b.BOOKED_AT) = TRUNC(CURRENT_DATE) THEN 1 ELSE 0 END AS "can_reschedule"
             FROM HRS_INTERVIEW_BOOKING b
             JOIN HRS_INTERVIEW_SCHEDULE s ON s.SCHEDULE_ID = b.SCHEDULE_ID
             JOIN HRS_LAMARAN l ON l.LAMARAN_ID = b.LAMARAN_ID
             WHERE l.PROFILE_KANDIDAT_ID = :login_id
               AND b.LAMARAN_ID = :application_id
               AND b.INTERVIEW_TYPE = :interview_type
               AND b.BOOKING_STATUS = \'BOOKED\'
               ' . $psychotest_eligibility_clause,
            $parameters
        );
        return $rows[0] ?? null;
    }

    /** Verify that an application has an active, confirmed interview booking. */
    public function application_has_confirmed_interview_booking( string $application_id, string $interview_type = 'HR' ): bool {
        if ( ! ctype_digit( $application_id ) || '0' === $application_id ) {
            return false;
        }

        $interview_type = strtoupper( trim( $interview_type ) );
        if ( ! in_array( $interview_type, [ 'HR', 'USER' ], true ) ) {
            return false;
        }

        $this->last_error = null;
        try {
            $connection = $this->get_connection();

            if ( $this->has_interview_booking_table() ) {
                $statement = $connection->prepare(
                    'SELECT COUNT(*)
                     FROM HRS_INTERVIEW_BOOKING
                     WHERE lamaran_id = :application_id
                       AND interview_type = :interview_type
                       AND booking_status = \'BOOKED\''
                );
                $statement->execute(
                    [
                        'application_id' => (int) $application_id,
                        'interview_type' => $interview_type,
                    ]
                );
                return 0 < (int) $statement->fetchColumn();
            }

            $legacy_table = $connection->prepare(
                'SELECT COUNT(*) FROM USER_TABLES WHERE TABLE_NAME = :table_name'
            );
            $legacy_table->execute( [ 'table_name' => 'HRS_BOOKING_INTERVIEW' ] );
            if ( 0 < (int) $legacy_table->fetchColumn() ) {
                $legacy = $connection->prepare(
                    'SELECT COUNT(*)
                     FROM HRS_BOOKING_INTERVIEW
                     WHERE lamaran_id = :application_id
                       AND jenis_wawancara = :interview_type
                       AND UPPER(TRIM(status_pemesanan)) = \'CONFIRMED\''
                );
                $legacy->execute(
                    [
                        'application_id' => (int) $application_id,
                        'interview_type' => 'HR' === $interview_type ? 'INTERVIEW_HR' : 'INTERVIEW_USER',
                    ]
                );
                if ( 0 < (int) $legacy->fetchColumn() ) {
                    return true;
                }
            }

            $legacy_schedule = $connection->prepare(
                'SELECT COUNT(*) FROM USER_TABLES WHERE TABLE_NAME = :table_name'
            );
            $legacy_schedule->execute( [ 'table_name' => 'HRS_JADWAL_KANDIDAT' ] );
            if ( 0 < (int) $legacy_schedule->fetchColumn() ) {
                $schedule = $connection->prepare(
                    'SELECT COUNT(*)
                     FROM HRS_JADWAL_KANDIDAT j
                     JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.kandidat_id = j.kandidat_id
                     JOIN HRS_LAMARAN l ON l.profile_kandidat_id = pkl.profile_kandidat_login
                     WHERE l.lamaran_id = :application_id
                       AND j.tanggal_wawancara IS NOT NULL'
                );
                $schedule->execute( [ 'application_id' => (int) $application_id ] );
                return 0 < (int) $schedule->fetchColumn();
            }
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_error( 'Interview booking verification failed', $exception );
        }

        return false;
    }

    /** @return array{success: bool, error?: string, schedule?: array<string, mixed>} */
    public function book_applicant_interview_slot( string $login_id, string $application_id, string $interview_type, int $schedule_id, bool $reschedule = false ): array {
        $interview_type = strtoupper( trim( $interview_type ) );
        if (
            ! ctype_digit( $login_id )
            || '0' === $login_id
            || ! ctype_digit( $application_id )
            || '0' === $application_id
            || ! in_array( $interview_type, [ 'HR', 'USER' ], true )
            || $schedule_id < 1
        ) {
            return [ 'success' => false, 'error' => 'invalid_booking_data' ];
        }
        if ( ! $this->has_interview_schedule_table() || ! $this->has_interview_booking_table() ) {
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();

            $application = $connection->prepare(
                'SELECT UPPER(TRIM(STATUS_TERKINI)), UPPER(TRIM(NVL(STATUS_AKHIR, \'-\'))) FROM HRS_LAMARAN WHERE LAMARAN_ID = :application_id AND PROFILE_KANDIDAT_ID = :login_id FOR UPDATE'
            );
            $application->execute( [ 'application_id' => $application_id, 'login_id' => $login_id ] );
            $application_status = $application->fetch( PDO::FETCH_NUM );
            $required_status = 'HR' === $interview_type ? 'INTERVIEW_HR' : 'INTERVIEW_USER';
            if ( ! is_array( $application_status ) || $required_status !== $application_status[0] || in_array( $application_status[1], [ 'DITERIMA', 'ACCEPTED', 'DITOLAK', 'REJECTED' ], true ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'stage_not_eligible' ];
            }
            if ( 'HR' === $interview_type ) {
                if ( ! $this->has_psychotest_candidate_score_columns() ) {
                    $connection->rollBack();
                    return [ 'success' => false, 'error' => 'service_unavailable' ];
                }
                if ( ! $this->application_has_completed_psychotest( $connection, $application_id ) ) {
                    $connection->rollBack();
                    return [ 'success' => false, 'error' => 'stage_not_eligible' ];
                }
            }

            $existing_booking = $connection->prepare(
                'SELECT BOOKING_ID AS "booking_id", SCHEDULE_ID AS "schedule_id",
                        CASE WHEN TRUNC(BOOKED_AT) = TRUNC(CURRENT_DATE) THEN 1 ELSE 0 END AS "can_reschedule"
                 FROM HRS_INTERVIEW_BOOKING
                 WHERE LAMARAN_ID = :application_id AND INTERVIEW_TYPE = :interview_type AND BOOKING_STATUS = \'BOOKED\'
                 FOR UPDATE'
            );
            $existing_booking->execute( [ 'application_id' => $application_id, 'interview_type' => $interview_type ] );
            $current_booking = $existing_booking->fetch( PDO::FETCH_ASSOC );
            if ( $reschedule && ! is_array( $current_booking ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'booking_not_found' ];
            }
            if ( $reschedule && '1' !== (string) $current_booking['can_reschedule'] ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'reschedule_window_closed' ];
            }
            if ( ! $reschedule && is_array( $current_booking ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'already_booked' ];
            }
            if ( $reschedule && (int) $current_booking['schedule_id'] === $schedule_id ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'same_slot' ];
            }

            $schedule = $connection->prepare(
                'SELECT CAPACITY, TO_CHAR(SCHEDULE_DATE, \'YYYY-MM-DD\') AS "schedule_date",
                        START_TIME AS "start_time", END_TIME AS "end_time",
                        METHOD AS "method", PLATFORM AS "platform", LOCATION AS "location"
                 FROM HRS_INTERVIEW_SCHEDULE
                 WHERE SCHEDULE_ID = :schedule_id AND INTERVIEW_TYPE = :interview_type
                   AND SCHEDULE_DATE >= TRUNC(CURRENT_DATE)
                 FOR UPDATE'
            );
            $schedule->execute( [ 'schedule_id' => $schedule_id, 'interview_type' => $interview_type ] );
            $schedule_row = $schedule->fetch( PDO::FETCH_ASSOC );
            if ( ! is_array( $schedule_row ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'slot_unavailable' ];
            }
            $slot_start = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i',
                (string) $schedule_row['schedule_date'] . ' ' . substr( (string) $schedule_row['start_time'], 0, 5 ),
                wp_timezone()
            );
            if ( ! $slot_start instanceof DateTimeImmutable || $slot_start <= new DateTimeImmutable( 'now', wp_timezone() ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'slot_unavailable' ];
            }

            $count = $connection->prepare(
                'SELECT COUNT(*) FROM HRS_INTERVIEW_BOOKING WHERE SCHEDULE_ID = :schedule_id AND BOOKING_STATUS = \'BOOKED\''
            );
            $count->execute( [ 'schedule_id' => $schedule_id ] );
            if ( (int) $count->fetchColumn() >= (int) $schedule_row['CAPACITY'] ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'slot_full' ];
            }

            if ( $reschedule ) {
                $save_booking = $connection->prepare(
                    'UPDATE HRS_INTERVIEW_BOOKING SET SCHEDULE_ID = :schedule_id WHERE BOOKING_ID = :booking_id'
                );
                $save_booking->execute(
                    [
                        'schedule_id' => $schedule_id,
                        'booking_id' => (int) $current_booking['booking_id'],
                    ]
                );
            } else {
                $save_booking = $connection->prepare(
                    'INSERT INTO HRS_INTERVIEW_BOOKING (LAMARAN_ID, SCHEDULE_ID, INTERVIEW_TYPE, BOOKING_STATUS, BOOKED_AT) VALUES (:application_id, :schedule_id, :interview_type, \'BOOKED\', CURRENT_TIMESTAMP)'
                );
                $save_booking->execute(
                    [
                        'application_id' => $application_id,
                        'schedule_id' => $schedule_id,
                        'interview_type' => $interview_type,
                    ]
                );
            }
            $connection->commit();
            return [ 'success' => true, 'schedule' => $schedule_row ];
        } catch ( PDOException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            if ( $this->is_unique_violation( $exception ) ) {
                return [ 'success' => false, 'error' => 'already_booked' ];
            }
            $this->log_oracle_failure( 'Applicant interview slot booking failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        } catch ( RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Applicant interview slot booking failed', $exception );
            return [ 'success' => false, 'error' => 'service_unavailable' ];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_applicants(): array {
        return $this->fetch_all(
            'SELECT pkl.profile_kandidat_login AS "id", NVL(p.nama_lengkap, p.nama_kandidat) AS "name", NVL(p.email, pkl.email) AS "email", NVL(p.nomor_telepon, TO_CHAR(pkl.nomor_telepon)) AS "phone", p.pendidikan AS "education", NVL(pkl.created_at, p.dibuat_pada) AS "created_at" FROM HRS_PROFILE_KANDIDAT_LOGIN pkl JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id WHERE UPPER(pkl.status_akun) = :status ORDER BY NVL(pkl.created_at, p.dibuat_pada) DESC',
            [ 'status' => 'ACTIVE' ]
        );
    }

    public function get_active_applicant_count(): int {
        $rows = $this->fetch_all(
            'SELECT COUNT(DISTINCT pkl.kandidat_id) AS "candidate_count" FROM HRS_PROFILE_KANDIDAT_LOGIN pkl JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id WHERE UPPER(pkl.status_akun) = :status',
            [ 'status' => 'ACTIVE' ]
        );

        return (int) ( $rows[0]['candidate_count'] ?? 0 );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    /**
     * Return applications awaiting an HR interview and their latest psychotest score.
     *
     * @return array<int, array<string, mixed>>
     */
    public function get_hr_interview_candidates(): array {
        $this->last_error = null;
        $dept_id_expr = $this->get_vacancy_department_id_expression();
        $booking_table_available = $this->has_interview_booking_table();
        $schedule_interviewer_available = $booking_table_available && $this->has_interview_schedule_interviewer_column();
        $psychotest_score_expression = $this->has_psychotest_candidate_score_columns()
            ? '(SELECT MAX(h.nilai) KEEP (DENSE_RANK LAST ORDER BY h.dikumpulkan_pada NULLS FIRST, h.hasil_tes_psikologi NULLS FIRST) FROM HRS_HASIL_TES_PSIKOLOGI h WHERE h.kandidat_id = p.kandidat_id AND h.lamaran_id = l.lamaran_id)'
            : 'CAST(NULL AS NUMBER)';
        $scheduled_date_expression = $booking_table_available
            ? '(SELECT TO_CHAR(s.schedule_date, \'YYYY-MM-DD\') FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'HR\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1)'
            : '(SELECT MAX(TO_CHAR(j.tanggal_wawancara, \'YYYY-MM-DD\')) KEEP (DENSE_RANK LAST ORDER BY j.tanggal_wawancara NULLS FIRST, j.jadwal_id NULLS FIRST) FROM HRS_JADWAL_KANDIDAT j WHERE j.kandidat_id = p.kandidat_id)';
        $scheduled_time_expression = $booking_table_available
            ? '(SELECT s.start_time FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'HR\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1)'
            : '(SELECT MAX(j.jam_wawancara) KEEP (DENSE_RANK LAST ORDER BY j.tanggal_wawancara NULLS FIRST, j.jadwal_id NULLS FIRST) FROM HRS_JADWAL_KANDIDAT j WHERE j.kandidat_id = p.kandidat_id)';
        $scheduled_method_expression = $booking_table_available
            ? '(SELECT s.method FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'HR\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1)'
            : '(SELECT MAX(j.metode_wawancara) KEEP (DENSE_RANK LAST ORDER BY j.tanggal_wawancara NULLS FIRST, j.jadwal_id NULLS FIRST) FROM HRS_JADWAL_KANDIDAT j WHERE j.kandidat_id = p.kandidat_id)';
        $scheduled_location_expression = $booking_table_available
            ? '(SELECT CASE WHEN s.method = \'ONLINE\' THEN s.platform ELSE s.location END FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'HR\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1)'
            : '(SELECT MAX(j.lokasi_wawancara) KEEP (DENSE_RANK LAST ORDER BY j.tanggal_wawancara NULLS FIRST, j.jadwal_id NULLS FIRST) FROM HRS_JADWAL_KANDIDAT j WHERE j.kandidat_id = p.kandidat_id)';
        $scheduled_link_expression = $booking_table_available
            ? '(SELECT s.meeting_link FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'HR\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1)'
            : 'CAST(NULL AS VARCHAR2(500))';
        $scheduled_interviewer_expression = $schedule_interviewer_available
            ? '(SELECT s.interviewer_name FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'HR\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1)'
            : 'CAST(NULL AS VARCHAR2(100))';
        $hr_booking_expression = $booking_table_available
            ? 'CASE WHEN EXISTS (
                    SELECT 1
                    FROM HRS_INTERVIEW_BOOKING b
                    WHERE b.lamaran_id = l.lamaran_id
                      AND b.interview_type = \'HR\'
                      AND b.booking_status = \'BOOKED\'
                ) THEN 1 ELSE 0 END'
            : 'CASE WHEN EXISTS (
                    SELECT 1
                    FROM HRS_JADWAL_KANDIDAT j
                    WHERE j.kandidat_id = p.kandidat_id
                      AND j.tanggal_wawancara IS NOT NULL
                ) THEN 1 ELSE 0 END';
        $dept_id_expr = $this->get_vacancy_department_id_expression();
        $dept_name_expr = $this->get_vacancy_department_name_expression();
        return $this->fetch_all(
            'SELECT l.lamaran_id AS "application_id",
                    l.profile_kandidat_id AS "applicant_id",
                    l.status_terkini AS "status",
                    TO_CHAR(NVL(l.created_at, l.tanggal_melamar), \'YYYY-MM-DD HH24:MI:SS\') AS "created_at",
                    d.judul_pekerjaan AS "position",
                    NVL(vacancy_department.nama_departemen, ' . $dept_name_expr . ') AS "department",
                    ' . $dept_id_expr . ' AS "department_id",
                    d.lokasi_penempatan AS "location",
                    k.nama_dealer AS "dealer",
                    p.kandidat_id AS "candidate_id",
                    NVL(p.nama_lengkap, p.nama_kandidat) AS "candidate_name",
                    NVL(p.email, pkl.email) AS "candidate_email",
                    ' . $psychotest_score_expression . ' AS "psychotest_score",
                    ' . $scheduled_date_expression . ' AS "scheduled_interview_date",
                    ' . $scheduled_time_expression . ' AS "scheduled_interview_time",
                     ' . $scheduled_method_expression . ' AS "scheduled_interview_method",
                     ' . $scheduled_location_expression . ' AS "scheduled_interview_location",
                      ' . $scheduled_link_expression . ' AS "scheduled_interview_link",
                      ' . $scheduled_interviewer_expression . ' AS "scheduled_interviewer",
                      ' . $hr_booking_expression . ' AS "hr_booking_confirmed"
             FROM HRS_LAMARAN l
             JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id
             LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id
             LEFT JOIN HRS_DEPARTEMEN vacancy_department ON vacancy_department.departemen_id = ' . $dept_id_expr . '
             JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
             JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id
             WHERE UPPER(TRIM(l.status_terkini)) = \'INTERVIEW_HR\'
             ORDER BY NVL(l.created_at, l.tanggal_melamar), l.lamaran_id'
        );
    }

    /**
     * Return applications with a saved HR interview decision for the read-only results list.
     *
     * @return array<int, array<string, mixed>>
     */
    public function get_hr_interview_results(): array {
        $this->last_error = null;
        $dept_id_expr = $this->get_vacancy_department_id_expression();
        $dept_name_expr = $this->get_vacancy_department_name_expression();
        $route_columns_exist = $this->has_hr_user_interview_route_columns();
        $assigned_route_mode_expression = $route_columns_exist
            ? 'NVL(hr.user_interview_mode, \'DEPARTMENT\')'
            : '\'DEPARTMENT\'';
        $assigned_target_department_id_expression = $route_columns_exist
            ? 'NVL(hr.target_department_id, assigned_account.departemen_id)'
            : 'assigned_account.departemen_id';
        $psychotest_score_expression = $this->has_psychotest_candidate_score_columns()
            ? '(SELECT MAX(h.nilai) KEEP (DENSE_RANK LAST ORDER BY h.dikumpulkan_pada NULLS FIRST, h.hasil_tes_psikologi NULLS FIRST) FROM HRS_HASIL_TES_PSIKOLOGI h WHERE h.kandidat_id = p.kandidat_id AND h.lamaran_id = l.lamaran_id)'
            : 'CAST(NULL AS NUMBER)';
        $evaluation_columns_exist = $this->has_interview_evaluation_columns();
        $aspect_ratings_expression = $evaluation_columns_exist ? 'hr.penilaian_aspek_json' : 'CAST(NULL AS VARCHAR2(1000))';
        $psychotest_checklist_expression = $evaluation_columns_exist ? 'hr.checklist_psikotes_json' : 'CAST(NULL AS VARCHAR2(1000))';

        return $this->fetch_all(
            'SELECT l.lamaran_id AS "application_id",
                    l.profile_kandidat_id AS "applicant_id",
                    l.status_terkini AS "status",
                    TO_CHAR(NVL(l.created_at, l.tanggal_melamar), \'YYYY-MM-DD HH24:MI:SS\') AS "created_at",
                    d.judul_pekerjaan AS "position",
                    NVL(vacancy_department.nama_departemen, ' . $dept_name_expr . ') AS "department",
                    ' . $dept_id_expr . ' AS "department_id",
                    d.lokasi_penempatan AS "location",
                    k.nama_dealer AS "dealer",
                    p.kandidat_id AS "candidate_id",
                    NVL(p.nama_lengkap, p.nama_kandidat) AS "candidate_name",
                    NVL(p.email, pkl.email) AS "candidate_email",
                    ' . $psychotest_score_expression . ' AS "psychotest_score",
                    hr.status_hasil AS "hr_interview_result",
                    ' . $assigned_route_mode_expression . ' AS "user_interview_mode",
                    hr.role_akses_id AS "user_interview_assignee_id",
                    ' . $assigned_target_department_id_expression . ' AS "assigned_department_id",
                    hr.penilaian AS "hr_interview_rating",
                    hr.rekomendasi AS "hr_interview_recommendation",
                    hr.nama_pewawancara AS "hr_interviewer",
                    TO_CHAR(hr.tanggal_wawancara, \'YYYY-MM-DD\') AS "hr_interview_date",
                    hr.catatan_wawancara AS "hr_interview_notes",
                    hr.catatan_rekomendasi AS "hr_department_notes",
                    ' . $aspect_ratings_expression . ' AS "hr_aspect_ratings_json",
                    ' . $psychotest_checklist_expression . ' AS "hr_psychotest_checklist_json",
                    NVL(assigned_department.nama_departemen, hr.nama_departemen_tujuan) AS "assigned_department"
             FROM HRS_LAMARAN l
             JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id
             LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id
             LEFT JOIN HRS_DEPARTEMEN vacancy_department ON vacancy_department.departemen_id = ' . $dept_id_expr . '
             JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
             JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id
             JOIN HRS_HASIL_WAWANCARA_HR hr ON hr.lamaran_id = l.lamaran_id
             LEFT JOIN HRS_ROLE_AKSES assigned_account ON assigned_account.role_akses_id = hr.role_akses_id
             LEFT JOIN HRS_DEPARTEMEN assigned_department ON assigned_department.departemen_id = ' . $assigned_target_department_id_expression . '
             WHERE UPPER(TRIM(hr.status_hasil)) IN (\'LOLOS\', \'TIDAK_LOLOS\')
             ORDER BY hr.tanggal_wawancara DESC NULLS LAST, l.lamaran_id DESC'
        );
    }

    /**
     * Return the saved HR interview notes for a candidate, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function get_hr_interview_history( string $application_id ): array {
        if ( ! ctype_digit( $application_id ) || '0' === $application_id ) {
            return [];
        }

        $this->last_error = null;
        $evaluation_columns_exist = $this->has_interview_evaluation_columns();
        $aspect_ratings_expression = $evaluation_columns_exist ? 'h.penilaian_aspek_json' : 'CAST(NULL AS VARCHAR2(1000))';
        $psychotest_checklist_expression = $evaluation_columns_exist ? 'h.checklist_psikotes_json' : 'CAST(NULL AS VARCHAR2(1000))';
        return $this->fetch_all(
            'SELECT h.riwayat_id AS "history_id",
                    TO_CHAR(h.tanggal_wawancara, \'YYYY-MM-DD\') AS "interview_date",
                    h.nama_pewawancara AS "interviewer",
                    h.penilaian AS "rating",
                    h.rekomendasi AS "recommendation",
                    h.nama_departemen_tujuan AS "department",
                    h.role_akses_id AS "assigned_account_id",
                    u.departemen_id AS "assigned_department_id",
                    u.username AS "department_user",
                    h.catatan_wawancara AS "notes",
                    h.catatan_rekomendasi AS "department_notes",
                    ' . $aspect_ratings_expression . ' AS "aspect_ratings_json",
                    ' . $psychotest_checklist_expression . ' AS "psychotest_checklist_json",
                    TO_CHAR(h.dibuat_pada, \'YYYY-MM-DD HH24:MI:SS\') AS "created_at"
             FROM HRS_RIWAYAT_WAWANCARA_HR h
             LEFT JOIN HRS_ROLE_AKSES u ON u.role_akses_id = h.role_akses_id
             WHERE h.lamaran_id = :application_id
             ORDER BY h.dibuat_pada DESC, h.riwayat_id DESC',
            [ 'application_id' => $application_id ]
        );
    }

    /**
     * Return the current unsent HR interview draft for one application.
     *
     * @return array<string, mixed>
     */
    public function get_hr_interview_draft( string $application_id ): array {
        if ( ! ctype_digit( $application_id ) || '0' === $application_id || ! $this->has_hr_interview_draft_table() ) {
            return [];
        }

        $rows = $this->fetch_all(
            'SELECT catatan_wawancara AS "notes",
                    TO_CHAR(diperbarui_pada, \'YYYY-MM-DD HH24:MI:SS\') AS "updated_at"
             FROM HRS_DRAFT_WAWANCARA_HR
             WHERE lamaran_id = :application_id',
            [ 'application_id' => $application_id ]
        );
        return $rows[0] ?? [];
    }

    /**
     * Save an HR interview note draft without validating or advancing the interview.
     *
     * @return array{success: bool, error?: string}
     */
    public function save_hr_interview_draft( string $application_id, string $notes, string $updated_by ): array {
        $note_length = function_exists( 'mb_strlen' ) ? mb_strlen( $notes, 'UTF-8' ) : strlen( $notes );
        $updated_by = trim( $updated_by );
        $updated_by_length = function_exists( 'mb_strlen' ) ? mb_strlen( $updated_by, 'UTF-8' ) : strlen( $updated_by );
        if (
            ! ctype_digit( $application_id )
            || '0' === $application_id
            || 2000 < $note_length
            || '' === $updated_by
            || 100 < $updated_by_length
        ) {
            return [ 'success' => false, 'error' => 'Draft catatan wawancara tidak valid.' ];
        }
        if ( ! $this->has_hr_interview_draft_table() ) {
            return [ 'success' => false, 'error' => 'Terapkan migrasi Oracle 026 untuk mengaktifkan simpan otomatis catatan.' ];
        }

        $connection = null;
        $notes_stream_update = fopen( 'php://temp', 'w+b' );
        $notes_stream_insert = fopen( 'php://temp', 'w+b' );
        if ( false === $notes_stream_update || false === $notes_stream_insert ) {
            if ( is_resource( $notes_stream_update ) ) {
                fclose( $notes_stream_update );
            }
            if ( is_resource( $notes_stream_insert ) ) {
                fclose( $notes_stream_insert );
            }
            return [ 'success' => false, 'error' => 'Draft catatan tidak dapat disiapkan untuk disimpan.' ];
        }
        try {
            if (
                '' !== $notes
                && ( false === fwrite( $notes_stream_update, $notes ) || false === fwrite( $notes_stream_insert, $notes ) )
            ) {
                throw new RuntimeException( 'The HR interview draft could not be written to the temporary stream.' );
            }
            rewind( $notes_stream_update );
            rewind( $notes_stream_insert );
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $application = $connection->prepare(
                'SELECT status_terkini
                 FROM HRS_LAMARAN
                 WHERE lamaran_id = :application_id
                 FOR UPDATE'
            );
            $application->execute( [ 'application_id' => $application_id ] );
            $application_row = $application->fetch( PDO::FETCH_ASSOC );
            if ( ! is_array( $application_row ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Lamaran tidak ditemukan.' ];
            }
            if ( 'INTERVIEW_HR' !== strtoupper( trim( (string) $application_row['STATUS_TERKINI'] ) ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Draft hanya dapat disimpan selama lamaran berada di tahap Wawancara HR.' ];
            }

            $draft = $connection->prepare(
                'MERGE INTO HRS_DRAFT_WAWANCARA_HR draft
                 USING (SELECT :application_id_source AS lamaran_id FROM DUAL) source
                 ON (draft.lamaran_id = source.lamaran_id)
                 WHEN MATCHED THEN UPDATE SET
                    draft.catatan_wawancara = :notes_update,
                    draft.diperbarui_oleh = :updated_by_update,
                    draft.diperbarui_pada = CURRENT_TIMESTAMP
                 WHEN NOT MATCHED THEN INSERT (
                    lamaran_id, catatan_wawancara, diperbarui_oleh, diperbarui_pada
                 ) VALUES (
                    :application_id_insert, :notes_insert, :updated_by_insert, CURRENT_TIMESTAMP
                 )'
            );
            $draft->bindValue( ':application_id_source', $application_id );
            $draft->bindValue( ':application_id_insert', $application_id );
            $draft->bindValue( ':updated_by_update', $updated_by );
            $draft->bindValue( ':updated_by_insert', $updated_by );
            $draft->bindValue( ':notes_update', $notes_stream_update, PDO::PARAM_LOB );
            $draft->bindValue( ':notes_insert', $notes_stream_insert, PDO::PARAM_LOB );
            $draft->execute();
            $connection->commit();
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'HR interview draft save failed', $exception );
            return [ 'success' => false, 'error' => 'Catatan wawancara belum tersimpan. Periksa koneksi Oracle lalu coba kembali.' ];
        } finally {
            fclose( $notes_stream_update );
            fclose( $notes_stream_insert );
        }
    }

    /**
     * Save an HR note without advancing the application.
     *
     * @return array{success: bool, error?: string}
     */
    public function save_hr_interview_note(
        string $application_id,
        string $interview_date,
        string $rating,
        string $recommendation,
        string $interviewer,
        string $notes,
        int $department_id,
        int $department_account_id,
        string $department_notes,
        array $aspect_ratings,
        array $psychotest_checklist
    ): array {
        $normalized_ratings = self::normalize_interview_aspect_ratings( $aspect_ratings );
        $normalized_checklist = self::normalize_psychotest_checklist( $psychotest_checklist );
        if ( null === $normalized_ratings || null === $normalized_checklist ) {
            return [ 'success' => false, 'error' => 'Nilai aspek atau checklist psikotes tidak valid.' ];
        }
        $rating = $normalized_ratings['rating'];
        $validated = $this->validate_hr_interview_note_data(
            $application_id,
            $interview_date,
            $rating,
            $recommendation,
            $interviewer,
            $notes,
            $department_id,
            $department_account_id,
            $department_notes
        );
        if ( ! $validated ) {
            return [ 'success' => false, 'error' => 'Data catatan wawancara HR tidak valid.' ];
        }
        if ( ! $this->has_interview_evaluation_columns() ) {
            return [ 'success' => false, 'error' => 'Terapkan migrasi Oracle 025 sebelum menyimpan evaluasi wawancara terstruktur.' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $application = $connection->prepare(
                'SELECT l.status_terkini
                 FROM HRS_LAMARAN l
                 WHERE l.lamaran_id = :application_id
                 FOR UPDATE OF l.status_terkini'
            );
            $application->execute( [ 'application_id' => $application_id ] );
            $application_row = $application->fetch( PDO::FETCH_ASSOC );
            if ( ! is_array( $application_row ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Lamaran tidak ditemukan.' ];
            }
            if ( 'INTERVIEW_HR' !== strtoupper( trim( (string) $application_row['STATUS_TERKINI'] ) ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Lamaran tidak lagi menunggu wawancara HR.' ];
            }

            $department_name = '';
            if ( $department_account_id > 0 ) {
                $recipient = $this->validate_hr_interview_recipient( $connection, $department_id, $department_account_id );
                $department_name = $recipient['department_name'];
            } elseif ( $department_id > 0 ) {
                $department_name = $this->get_department_name( $connection, $department_id );
            }
            $this->insert_hr_interview_note_history(
                $connection,
                $application_id,
                $interview_date,
                $rating,
                $recommendation,
                $interviewer,
                $notes,
                $department_name,
                $department_account_id,
                $department_notes,
                $normalized_ratings['json'],
                $normalized_checklist['json']
            );

            $connection->commit();
            return [ 'success' => true ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => $exception->getMessage() ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'HR interview note save failed', $exception );
            return [ 'success' => false, 'error' => 'Catatan wawancara HR gagal disimpan ke Oracle.' ];
        }
    }

    /**
     * Save the HR interview decision, application status, and tracking event atomically.
     *
     * @return array{success: bool, error?: string}
     */
    public function save_hr_interview_result(
        string $application_id,
        string $result,
        int $department_id,
        int $department_account_id,
        string $user_interview_mode,
        string $interviewer,
        string $notes,
        string $interview_date,
        string $rating,
        string $department_notes,
        string $changed_by,
        array $aspect_ratings,
        array $psychotest_checklist
    ): array {
        $result = strtoupper( trim( $result ) );
        $user_interview_mode = strtoupper( trim( $user_interview_mode ) );
        $changed_by = trim( $changed_by );
        $recommendation = self::get_hr_recommendation_for_result( $result );
        $normalized_ratings = self::normalize_interview_aspect_ratings( $aspect_ratings );
        $normalized_checklist = self::normalize_psychotest_checklist( $psychotest_checklist );
        if ( null === $normalized_ratings || null === $normalized_checklist ) {
            return [ 'success' => false, 'error' => 'Nilai aspek atau checklist psikotes tidak valid.' ];
        }
        $rating = $normalized_ratings['rating'];
        $changed_by_length = function_exists( 'mb_strlen' ) ? mb_strlen( $changed_by, 'UTF-8' ) : strlen( $changed_by );
        if (
            null === $recommendation
            || '' === $changed_by
            || 100 < $changed_by_length
            || ! in_array( $user_interview_mode, [ 'DEPARTMENT', 'HR' ], true )
            || ( 'LOLOS' === $result && ( $department_id < 1 || $department_account_id < 1 ) )
            || ( 'TIDAK_LOLOS' === $result && 0 !== $department_account_id )
            || ! $this->validate_hr_interview_note_data(
                $application_id,
                $interview_date,
                $rating,
                $recommendation,
                $interviewer,
                $notes,
                $department_id,
                $department_account_id,
                $department_notes
            )
        ) {
            return [ 'success' => false, 'error' => 'Data hasil wawancara HR tidak valid.' ];
        }
        if ( ! $this->has_interview_evaluation_columns() ) {
            return [ 'success' => false, 'error' => 'Terapkan migrasi Oracle 025 sebelum menyimpan evaluasi wawancara terstruktur.' ];
        }
        if ( ! $this->has_hr_user_interview_route_columns() ) {
            return [ 'success' => false, 'error' => 'Terapkan migrasi Oracle 028 sebelum menyimpan rute Wawancara User.' ];
        }
        if ( ! $this->application_has_confirmed_interview_booking( $application_id, 'HR' ) ) {
            return [ 'success' => false, 'error' => 'Pelamar belum memesan jadwal wawancara HR. Keputusan belum dapat disimpan.' ];
        }

        $interviewer = trim( $interviewer );
        $notes = trim( $notes );
        $department_notes = trim( $department_notes );
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $application = $connection->prepare(
                'SELECT l.status_terkini
                 FROM HRS_LAMARAN l
                 WHERE l.lamaran_id = :application_id
                 FOR UPDATE OF l.status_terkini'
            );
            $application->execute( [ 'application_id' => $application_id ] );
            $application_row = $application->fetch( PDO::FETCH_ASSOC );
            if ( ! is_array( $application_row ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Lamaran tidak ditemukan.' ];
            }
            if ( 'INTERVIEW_HR' !== strtoupper( trim( (string) $application_row['STATUS_TERKINI'] ) ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Lamaran tidak lagi menunggu wawancara HR.' ];
            }

            $department_name = '';
            $recipient = null;
            if ( 'LOLOS' === $result ) {
                $recipient_role = 'HR' === $user_interview_mode ? 'ADMIN_HR' : 'KEPALA_DEPARTEMEN';
                $recipient = $this->validate_hr_interview_recipient(
                    $connection,
                    $department_id,
                    $department_account_id,
                    $recipient_role
                );
                $department_name = 'HR' === $user_interview_mode
                    ? $this->get_department_name( $connection, $department_id )
                    : $recipient['department_name'];
                if (
                    (string) $department_id !== $this->get_application_vacancy_department_id( $connection, $application_id )
                    && '' === $department_notes
                ) {
                    throw new InvalidArgumentException( 'Alasan wajib diisi saat penempatan berbeda dari departemen lowongan.' );
                }
            } elseif ( $department_id > 0 ) {
                $department_name = $this->get_department_name( $connection, $department_id );
            }

            $recommendation = trim( $recommendation );
            $insert_result = $connection->prepare(
                'INSERT INTO HRS_HASIL_WAWANCARA_HR (
                    LAMARAN_ID, STATUS_HASIL, REKOMENDASI, CATATAN_WAWANCARA,
                    NAMA_PEWAWANCARA, ROLE_AKSES_ID, TANGGAL_WAWANCARA, PENILAIAN,
                    CATATAN_REKOMENDASI, NAMA_DEPARTEMEN_TUJUAN, PENILAIAN_ASPEK_JSON,
                    CHECKLIST_PSIKOTES_JSON, TARGET_DEPARTMENT_ID, USER_INTERVIEW_MODE,
                    DIBUAT_PADA, DIPERBARUI_PADA
                ) VALUES (
                    :application_id, :result, :recommendation, :notes,
                    :interviewer, :account_id, TO_DATE(:interview_date, \'YYYY-MM-DD\'), :rating,
                    :department_notes, :department_name, :aspect_ratings_json, :psychotest_checklist_json,
                    :target_department_id, :user_interview_mode, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )'
            );
            $insert_result->execute(
                [
                    'application_id' => $application_id,
                    'result' => $result,
                    'recommendation' => $recommendation,
                    'notes' => '' !== $notes ? $notes : null,
                    'interviewer' => $interviewer,
                    'account_id' => 'LOLOS' === $result ? $department_account_id : null,
                    'interview_date' => $interview_date,
                    'rating' => $rating,
                    'department_notes' => '' !== $department_notes ? $department_notes : null,
                    'department_name' => '' !== $department_name ? $department_name : null,
                    'aspect_ratings_json' => $normalized_ratings['json'],
                    'psychotest_checklist_json' => $normalized_checklist['json'],
                    'target_department_id' => 'LOLOS' === $result ? $department_id : null,
                    'user_interview_mode' => $user_interview_mode,
                ]
            );

            if ( 'LOLOS' === $result && 'DEPARTMENT' === $user_interview_mode ) {
                $this->insert_user_department_assignment_history(
                    $connection,
                    $application_id,
                    null,
                    '',
                    null,
                    '',
                    $department_account_id,
                    $recipient['account_name'],
                    $department_id,
                    $department_name,
                    '' !== $department_notes ? $department_notes : 'Penugasan awal setelah wawancara HR.',
                    $changed_by
                );
            }

            $this->insert_hr_interview_note_history(
                $connection,
                $application_id,
                $interview_date,
                $rating,
                $recommendation,
                $interviewer,
                $notes,
                $department_name,
                'LOLOS' === $result && 'DEPARTMENT' === $user_interview_mode ? $department_account_id : 0,
                $department_notes,
                $normalized_ratings['json'],
                $normalized_checklist['json']
            );

            $next_status = 'LOLOS' === $result ? 'INTERVIEW_USER' : 'DITOLAK';
            $update_application = $connection->prepare(
                'UPDATE HRS_LAMARAN
                 SET STATUS_TERKINI = :status,
                     STATUS_AKHIR = CASE WHEN :is_rejected = 1 THEN :final_status ELSE NULL END,
                     UPDATED_AT = CURRENT_TIMESTAMP
                 WHERE LAMARAN_ID = :application_id'
            );
            $update_application->execute(
                [
                    'status' => $next_status,
                    'is_rejected' => 'LOLOS' === $result ? 0 : 1,
                    'final_status' => 'LOLOS' === $result ? null : 'DITOLAK',
                    'application_id' => $application_id,
                ]
            );
            if ( 1 !== $update_application->rowCount() ) {
                throw new RuntimeException( 'HR interview application status was not updated.' );
            }

            $history_note = 'Hasil wawancara HR: ' . $result . '. ' . $recommendation . '.';
            $history = $connection->prepare(
                'INSERT INTO HRS_RIWAYAT_STATUS_PELAMAR (
                    LAMARAN_ID, TAHAP_SELEKSI, STATUS_SELEKSI, TANGGAL_STATUS, KETERANGAN_PELAMAR
                ) VALUES (
                    :application_id, :stage, :status, CURRENT_TIMESTAMP, :note
                )'
            );
            $history->execute(
                [
                    'application_id' => $application_id,
                    'stage' => 'LOLOS' === $result ? 'INTERVIEW_USER' : 'INTERVIEW_HR',
                    'status' => $next_status,
                    'note' => $history_note,
                ]
            );

            if ( $this->has_hr_interview_draft_table() ) {
                $delete_draft = $connection->prepare(
                    'DELETE FROM HRS_DRAFT_WAWANCARA_HR WHERE lamaran_id = :application_id'
                );
                $delete_draft->execute( [ 'application_id' => $application_id ] );
            }

            $connection->commit();
            return [ 'success' => true ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => $exception->getMessage() ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'HR interview result save failed', $exception );
            return [ 'success' => false, 'error' => 'Hasil wawancara HR gagal disimpan ke Oracle. Periksa koneksi dan penerapan migrasi 025.' ];
        }
    }

    /**
     * Assign an HR-cleared application to one active User Department account.
     *
     * @return array{success: bool, error?: string}
     */
    public function assign_application_to_user_department(
        string $application_id,
        int $department_id,
        int $department_account_id,
        string $interviewer,
        string $reason
    ): array {
        $interviewer = trim( $interviewer );
        $reason = trim( $reason );
        $interviewer_length = function_exists( 'mb_strlen' ) ? mb_strlen( $interviewer, 'UTF-8' ) : strlen( $interviewer );
        $reason_length = function_exists( 'mb_strlen' ) ? mb_strlen( $reason, 'UTF-8' ) : strlen( $reason );
        if (
            ! ctype_digit( $application_id )
            || '0' === $application_id
            || $department_id < 1
            || $department_account_id < 1
            || '' === $interviewer
            || 100 < $interviewer_length
            || '' === $reason
            || 1000 < $reason_length
        ) {
            return [ 'success' => false, 'error' => 'Data penugasan Wawancara User tidak valid.' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $application = $connection->prepare(
                'SELECT UPPER(TRIM(l.status_terkini)) AS "status"
                 FROM HRS_LAMARAN l
                 WHERE l.lamaran_id = :application_id
                 FOR UPDATE OF l.status_terkini'
            );
            $application->execute( [ 'application_id' => $application_id ] );
            $application_row = $application->fetch( PDO::FETCH_ASSOC );
            if ( ! is_array( $application_row ) ) {
                throw new InvalidArgumentException( 'Lamaran tidak ditemukan.' );
            }

            $current_status = (string) ( $application_row['status'] ?? '' );
            if ( 'INTERVIEW_USER' !== $current_status ) {
                throw new InvalidArgumentException( 'Penugasan User Department hanya dapat diperbarui setelah hasil Wawancara HR yang lolos tersimpan.' );
            }
            $existing_user_result = $connection->prepare(
                'SELECT COUNT(*) FROM HRS_HASIL_WAWANCARA_USER WHERE lamaran_id = :application_id'
            );
            $existing_user_result->execute( [ 'application_id' => $application_id ] );
            if ( 0 < (int) $existing_user_result->fetchColumn() ) {
                throw new InvalidArgumentException( 'Kandidat sudah memiliki hasil Wawancara User. Gunakan aksi Pindahkan ke Departemen Lain pada detail wawancara agar hasil lama tersimpan.' );
            }

            $recipient = $this->validate_hr_interview_recipient( $connection, $department_id, $department_account_id );
            $previous_query = $connection->prepare(
                'SELECT hr.role_akses_id AS "account_id",
                        NVL(old_account.nama_lengkap, old_account.username) AS "account_name",
                        old_account.departemen_id AS "department_id",
                        NVL(old_department.nama_departemen, NVL(old_account.nama_departemen, hr.nama_departemen_tujuan)) AS "department_name"
                 FROM HRS_HASIL_WAWANCARA_HR hr
                 LEFT JOIN HRS_ROLE_AKSES old_account ON old_account.role_akses_id = hr.role_akses_id
                 LEFT JOIN HRS_DEPARTEMEN old_department ON old_department.departemen_id = old_account.departemen_id
                 WHERE hr.lamaran_id = :application_id'
            );
            $previous_query->execute( [ 'application_id' => $application_id ] );
            $previous = $previous_query->fetch( PDO::FETCH_ASSOC );

            $existing_result = $connection->prepare(
                'SELECT status_hasil
                 FROM HRS_HASIL_WAWANCARA_HR
                 WHERE lamaran_id = :application_id
                 FOR UPDATE'
            );
            $existing_result->execute( [ 'application_id' => $application_id ] );
            $existing_status = $existing_result->fetchColumn();
            if ( false === $existing_status || 'LOLOS' !== strtoupper( trim( (string) $existing_status ) ) ) {
                throw new InvalidArgumentException( 'Hasil Wawancara HR yang tersimpan tidak cocok dengan tahap lamaran ini.' );
            }

            $save_result = $connection->prepare(
                'UPDATE HRS_HASIL_WAWANCARA_HR
                 SET ROLE_AKSES_ID = :account_id,
                     NAMA_DEPARTEMEN_TUJUAN = :department_name,
                     DIPERBARUI_PADA = CURRENT_TIMESTAMP
                 WHERE LAMARAN_ID = :application_id'
            );
            $save_result->execute(
                [
                    'account_id' => $department_account_id,
                    'department_name' => $recipient['department_name'],
                    'application_id' => $application_id,
                ]
            );
            if ( 1 !== $save_result->rowCount() ) {
                throw new RuntimeException( 'User Department assignment was not updated.' );
            }

            $this->insert_user_department_assignment_history(
                $connection,
                $application_id,
                is_array( $previous ) && null !== $previous['account_id'] ? (int) $previous['account_id'] : null,
                (string) ( $previous['account_name'] ?? '' ),
                is_array( $previous ) && null !== $previous['department_id'] ? (int) $previous['department_id'] : null,
                (string) ( $previous['department_name'] ?? '' ),
                $department_account_id,
                $recipient['account_name'],
                $department_id,
                $recipient['department_name'],
                $reason,
                $interviewer
            );

            $connection->commit();
            return [ 'success' => true ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => $exception->getMessage() ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'User Department assignment failed', $exception );
            return [ 'success' => false, 'error' => 'Penugasan Wawancara User gagal disimpan ke Oracle. Periksa koneksi dan penerapan migrasi 024.' ];
        }
    }

    /**
     * Transfer a completed User interview to a different department without losing its result.
     *
     * @return array{success: bool, error?: string}
     */
    public function transfer_completed_user_interview_to_department(
        string $application_id,
        int $department_account_id,
        string $changed_by,
        string $reason
    ): array {
        $changed_by = trim( $changed_by );
        $reason = trim( $reason );
        if (
            ! ctype_digit( $application_id )
            || '0' === $application_id
            || $department_account_id < 1
            || '' === $changed_by
            || '' === $reason
        ) {
            return [ 'success' => false, 'error' => 'Data pemindahan Wawancara User tidak valid.' ];
        }

        $changed_by_length = function_exists( 'mb_strlen' ) ? mb_strlen( $changed_by, 'UTF-8' ) : strlen( $changed_by );
        $reason_length = function_exists( 'mb_strlen' ) ? mb_strlen( $reason, 'UTF-8' ) : strlen( $reason );
        if ( 100 < $changed_by_length || 1000 < $reason_length ) {
            return [ 'success' => false, 'error' => 'Nama HR maksimal 100 karakter dan alasan pemindahan maksimal 1000 karakter.' ];
        }
        if ( ! $this->user_interview_round_history_available() ) {
            return [
                'success' => false,
                'error' => $this->has_error()
                    ? 'Skema Oracle tidak dapat diperiksa. Coba kembali atau hubungi administrator.'
                    : 'Terapkan migrasi Oracle 027 sebelum memindahkan kandidat agar hasil lama tersimpan sebagai riwayat.',
            ];
        }
        if ( ! $this->has_hr_user_interview_route_columns() ) {
            return [ 'success' => false, 'error' => 'Terapkan migrasi Oracle 028 sebelum memindahkan penugasan Wawancara User.' ];
        }
        if ( ! $this->has_interview_booking_table() ) {
            return [ 'success' => false, 'error' => 'Terapkan migrasi jadwal wawancara User sebelum memindahkan kandidat.' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $application_query = $connection->prepare(
                'SELECT UPPER(TRIM(l.status_terkini)) AS "application_status",
                        UPPER(TRIM(NVL(l.status_akhir, \'-\'))) AS "final_status",
                        p.kandidat_id AS "candidate_id",
                        hr.role_akses_id AS "current_account_id",
                        current_account.nama_lengkap AS "current_account_name",
                        current_account.peran AS "current_account_role",
                        current_account.status_akun AS "current_account_status",
                        NVL(hr.user_interview_mode, \'DEPARTMENT\') AS "current_route_mode",
                        NVL(hr.target_department_id, current_account.departemen_id) AS "current_department_id",
                        NVL(current_department.nama_departemen, hr.nama_departemen_tujuan) AS "current_department_name"
                 FROM HRS_LAMARAN l
                 JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
                 JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id
                 JOIN HRS_HASIL_WAWANCARA_HR hr ON hr.lamaran_id = l.lamaran_id
                 LEFT JOIN HRS_ROLE_AKSES current_account ON current_account.role_akses_id = hr.role_akses_id
                 LEFT JOIN HRS_DEPARTEMEN current_department ON current_department.departemen_id = NVL(hr.target_department_id, current_account.departemen_id)
                 WHERE l.lamaran_id = :application_id
                 FOR UPDATE OF l.status_terkini'
            );
            $application_query->execute( [ 'application_id' => $application_id ] );
            $application = $application_query->fetch( PDO::FETCH_ASSOC );
            if ( ! is_array( $application ) ) {
                throw new InvalidArgumentException( 'Lamaran tidak ditemukan.' );
            }
            if ( 'INTERVIEW_USER' !== (string) ( $application['application_status'] ?? '' ) || '-' !== (string) ( $application['final_status'] ?? '-' ) ) {
                throw new InvalidArgumentException( 'Kandidat hanya dapat dipindahkan selama masih berada di tahap Wawancara User dan belum memiliki keputusan final.' );
            }

            $current_account_id = (int) ( $application['current_account_id'] ?? 0 );
            $current_department_id = (int) ( $application['current_department_id'] ?? 0 );
            $current_department_name = trim( (string) ( $application['current_department_name'] ?? '' ) );
            $current_route_mode = strtoupper( trim( (string) ( $application['current_route_mode'] ?? 'DEPARTMENT' ) ) );
            $expected_current_role = 'HR' === $current_route_mode ? 'ADMIN_HR' : 'KEPALA_DEPARTEMEN';
            if (
                $current_account_id < 1
                || ! in_array( $current_route_mode, [ 'DEPARTMENT', 'HR' ], true )
                || $expected_current_role !== strtoupper( trim( (string) ( $application['current_account_role'] ?? '' ) ) )
                || 'ACTIVE' !== strtoupper( trim( (string) ( $application['current_account_status'] ?? '' ) ) )
                || $current_department_id < 1
                || '' === $current_department_name
            ) {
                throw new InvalidArgumentException( 'Rute wawancara dan departemen tujuan saat ini tidak dapat diverifikasi.' );
            }

            $target_account = $connection->prepare(
                'SELECT departemen_id
                 FROM HRS_ROLE_AKSES
                 WHERE role_akses_id = :account_id'
            );
            $target_account->execute( [ 'account_id' => $department_account_id ] );
            $target_department_id = (int) $target_account->fetchColumn();
            $recipient = $this->validate_hr_interview_recipient( $connection, $target_department_id, $department_account_id );
            if ( $current_department_id === (int) $recipient['department_id'] ) {
                throw new InvalidArgumentException( 'Pilih departemen tujuan yang berbeda dari departemen saat ini.' );
            }

            $result_query = $connection->prepare(
                'SELECT COUNT(*)
                 FROM HRS_HASIL_WAWANCARA_USER
                 WHERE lamaran_id = :application_id
                   AND UPPER(TRIM(nama_departemen)) = UPPER(TRIM(:current_department))
                   AND UPPER(TRIM(status_seleksi)) = UPPER(TRIM(:completed_status))'
            );
            $result_query->execute(
                [
                    'application_id' => $application_id,
                    'current_department' => $current_department_name,
                    'completed_status' => self::USER_INTERVIEW_COMPLETED_STATUS,
                ]
            );
            if ( 1 !== (int) $result_query->fetchColumn() ) {
                throw new InvalidArgumentException( 'Hasil Wawancara User belum tersedia atau tidak dapat dipindahkan.' );
            }

            $archive = $connection->prepare(
                'INSERT INTO HRS_RIWAYAT_WAWANCARA_USER
                 SELECT w.*, CURRENT_TIMESTAMP, :changed_by, :reason
                 FROM HRS_HASIL_WAWANCARA_USER w
                 WHERE w.lamaran_id = :application_id'
            );
            $archive->execute(
                [
                    'changed_by' => $changed_by,
                    'reason' => $reason,
                    'application_id' => $application_id,
                ]
            );
            $delete_result = $connection->prepare(
                'DELETE FROM HRS_HASIL_WAWANCARA_USER WHERE lamaran_id = :application_id'
            );
            $delete_result->execute( [ 'application_id' => $application_id ] );
            if ( 1 !== $delete_result->rowCount() ) {
                throw new RuntimeException( 'The current User interview result was not moved to history.' );
            }

            $delete_booking = $connection->prepare(
                'DELETE FROM HRS_INTERVIEW_BOOKING
                 WHERE lamaran_id = :application_id
                   AND interview_type = \'USER\'
                   AND booking_status = \'BOOKED\''
            );
            $delete_booking->execute( [ 'application_id' => $application_id ] );

            $legacy_booking_table = $connection->prepare(
                'SELECT COUNT(*) FROM USER_TABLES WHERE TABLE_NAME = :table_name'
            );
            $legacy_booking_table->execute( [ 'table_name' => 'HRS_BOOKING_INTERVIEW' ] );
            if ( 0 < (int) $legacy_booking_table->fetchColumn() ) {
                $delete_legacy_booking = $connection->prepare(
                    'DELETE FROM HRS_BOOKING_INTERVIEW
                     WHERE lamaran_id = :application_id
                       AND jenis_wawancara = \'INTERVIEW_USER\'
                       AND UPPER(TRIM(status_pemesanan)) = \'CONFIRMED\''
                );
                $delete_legacy_booking->execute( [ 'application_id' => $application_id ] );
            }

            $assignment = $connection->prepare(
                'UPDATE HRS_HASIL_WAWANCARA_HR
                 SET role_akses_id = :account_id,
                     target_department_id = :target_department_id,
                     user_interview_mode = \'DEPARTMENT\',
                     nama_departemen_tujuan = :department_name,
                     diperbarui_pada = CURRENT_TIMESTAMP
                 WHERE lamaran_id = :application_id'
            );
            $assignment->execute(
                [
                    'account_id' => $department_account_id,
                    'target_department_id' => (int) $recipient['department_id'],
                    'department_name' => $recipient['department_name'],
                    'application_id' => $application_id,
                ]
            );
            if ( 1 !== $assignment->rowCount() ) {
                throw new RuntimeException( 'The User Department assignment was not updated.' );
            }

            $this->insert_user_department_assignment_history(
                $connection,
                $application_id,
                'DEPARTMENT' === $current_route_mode ? $current_account_id : null,
                'DEPARTMENT' === $current_route_mode ? trim( (string) ( $application['current_account_name'] ?? '' ) ) : '',
                $current_department_id > 0 ? $current_department_id : null,
                $current_department_name,
                $department_account_id,
                $recipient['account_name'],
                (int) $recipient['department_id'],
                $recipient['department_name'],
                $reason,
                $changed_by
            );

            $status_history = $connection->prepare(
                'INSERT INTO HRS_RIWAYAT_STATUS_PELAMAR (lamaran_id, tahap_seleksi, status_seleksi, tanggal_status, keterangan_pelamar)
                 VALUES (:application_id, \'INTERVIEW_USER\', \'INTERVIEW_USER\', CURRENT_DATE, :note)'
            );
            $status_history->execute(
                [
                    'application_id' => $application_id,
                    'note' => 'Wawancara User dipindahkan dari ' . $current_department_name . ' ke ' . $recipient['department_name'] . '. Hasil wawancara sebelumnya disimpan sebagai riwayat. ' . $reason,
                ]
            );

            $connection->commit();
            return [ 'success' => true ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => $exception->getMessage() ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'User interview department transfer failed', $exception );
            return [ 'success' => false, 'error' => 'Pemindahan departemen gagal disimpan. Periksa koneksi Oracle dan penerapan migrasi 024/027.' ];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_user_interview_result_history( string $application_id ): array {
        if ( ! ctype_digit( $application_id ) || '0' === $application_id ) {
            return [];
        }
        if ( ! $this->user_interview_round_history_available() ) {
            return [];
        }

        $this->last_error = null;
        return $this->fetch_all(
            'SELECT nama_departemen AS "department",
                    nama_pewawancara AS "interviewer",
                    nilai_total AS "score",
                    rekomendasi AS "recommendation",
                    catatan_wawancara AS "notes",
                    TO_CHAR(tanggal_wawancara, \'YYYY-MM-DD\') AS "interview_date",
                    TO_CHAR(dipindahkan_pada, \'YYYY-MM-DD HH24:MI\') AS "transferred_at",
                    dipindahkan_oleh AS "transferred_by",
                    alasan_pemindahan AS "transfer_reason"
             FROM HRS_RIWAYAT_WAWANCARA_USER
             WHERE lamaran_id = :application_id
             ORDER BY dipindahkan_pada DESC, hasil_user DESC',
            [ 'application_id' => $application_id ]
        );
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    public function get_user_department_assignment_history( string $application_id ): array {
        if ( ! ctype_digit( $application_id ) || '0' === $application_id ) {
            return [];
        }

        $this->last_error = null;
        return $this->fetch_all(
            'SELECT old_department_name AS "old_department",
                    old_account_name AS "old_account",
                    new_department_name AS "new_department",
                    new_account_name AS "new_account",
                    alasan AS "reason",
                    diubah_oleh AS "changed_by",
                    TO_CHAR(dibuat_pada, \'YYYY-MM-DD HH24:MI:SS\') AS "changed_at"
             FROM HRS_RIWAYAT_PENUGASAN_USER
             WHERE lamaran_id = :application_id
             ORDER BY dibuat_pada DESC, riwayat_id DESC',
            [ 'application_id' => $application_id ]
        );
    }

    /**
     * @return bool
     */
    private function validate_hr_interview_note_data(
        string $application_id,
        string $interview_date,
        string $rating,
        string $recommendation,
        string $interviewer,
        string $notes,
        int $department_id,
        int $department_account_id,
        string $department_notes
    ): bool {
        $date = DateTime::createFromFormat( '!Y-m-d', $interview_date );
        $interviewer = trim( $interviewer );
        $notes = trim( $notes );
        $department_notes = trim( $department_notes );
        $interviewer_length = function_exists( 'mb_strlen' ) ? mb_strlen( $interviewer, 'UTF-8' ) : strlen( $interviewer );
        $note_length = function_exists( 'mb_strlen' ) ? mb_strlen( $notes, 'UTF-8' ) : strlen( $notes );
        $department_note_length = function_exists( 'mb_strlen' ) ? mb_strlen( $department_notes, 'UTF-8' ) : strlen( $department_notes );
        return ctype_digit( $application_id )
            && '0' !== $application_id
            && $date instanceof DateTime
            && $date->format( 'Y-m-d' ) === $interview_date
            && in_array( $rating, [ 'Sangat Baik', 'Baik', 'Cukup', 'Kurang' ], true )
            && in_array( $recommendation, [ 'Lanjut ke Tahap Berikutnya', 'Tidak Dilanjutkan' ], true )
            && '' !== $interviewer
            && 100 >= $interviewer_length
            && 2000 >= $note_length
            && 0 <= $department_id
            && ( 0 === $department_account_id || $department_id > 0 )
            && 1000 >= $department_note_length;
    }

    /**
     * Ensure the selected recipient is an active User Department account in the chosen department.
     *
     * @return array{department_id: string, department_name: string, account_name: string}
     */
    private function validate_hr_interview_recipient(
        PDO $connection,
        int $department_id,
        int $department_account_id,
        string $account_role = 'KEPALA_DEPARTEMEN'
    ): array {
        $account_role = strtoupper( trim( $account_role ) );
        if (
            $department_id < 1
            || $department_account_id < 1
            || ! in_array( $account_role, [ 'KEPALA_DEPARTEMEN', 'ADMIN_HR' ], true )
        ) {
            throw new InvalidArgumentException( 'Pilih departemen dan pewawancara yang valid.' );
        }
        $recipient = $connection->prepare(
            'SELECT u.departemen_id AS "department_id",
                    NVL(d.nama_departemen, u.nama_departemen) AS "department_name",
                    NVL(u.nama_lengkap, NVL(u.username, u.email)) AS "account_name"
             FROM HRS_ROLE_AKSES u
             LEFT JOIN HRS_DEPARTEMEN d ON d.departemen_id = u.departemen_id
             WHERE u.role_akses_id = :account_id
               AND u.peran = :account_role
               AND UPPER(TRIM(u.status_akun)) = \'ACTIVE\'
               AND (:account_role_scope = \'ADMIN_HR\' OR u.departemen_id = :department_id)'
        );
        $recipient->execute(
            [
                'account_id' => $department_account_id,
                'department_id' => $department_id,
                'account_role' => $account_role,
                'account_role_scope' => $account_role,
            ]
        );
        $recipient_row = $recipient->fetch( PDO::FETCH_ASSOC );
        if ( ! is_array( $recipient_row ) ) {
            throw new InvalidArgumentException(
                'ADMIN_HR' === $account_role
                    ? 'Akun HR harus aktif untuk dipilih sebagai pewawancara User.'
                    : 'Akun User Department harus aktif dan terdaftar pada departemen penempatan.'
            );
        }

        return [
            'department_id' => (string) ( $recipient_row['department_id'] ?? '' ),
            'department_name' => trim( (string) $recipient_row['department_name'] ),
            'account_name' => trim( (string) $recipient_row['account_name'] ),
        ];
    }

    private function get_department_name( PDO $connection, int $department_id ): string {
        if ( $department_id < 1 ) {
            throw new InvalidArgumentException( 'Departemen penempatan tidak valid.' );
        }
        $department = $connection->prepare(
            'SELECT nama_departemen FROM HRS_DEPARTEMEN WHERE departemen_id = :department_id'
        );
        $department->execute( [ 'department_id' => $department_id ] );
        $department_name = trim( (string) $department->fetchColumn() );
        if ( '' === $department_name ) {
            throw new InvalidArgumentException( 'Departemen penempatan tidak ditemukan.' );
        }
        return $department_name;
    }

    private function get_application_vacancy_department_id( PDO $connection, string $application_id ): string {
        $department_id_expression = $this->get_vacancy_department_id_expression();
        $query = $connection->prepare(
            'SELECT ' . $department_id_expression . ' AS "department_id"
             FROM HRS_LAMARAN l
             JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id
             LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id
             WHERE l.lamaran_id = :application_id'
        );
        $query->execute( [ 'application_id' => $application_id ] );
        return trim( (string) $query->fetchColumn() );
    }

    private function insert_user_department_assignment_history(
        PDO $connection,
        string $application_id,
        ?int $old_account_id,
        string $old_account_name,
        ?int $old_department_id,
        string $old_department_name,
        int $new_account_id,
        string $new_account_name,
        int $new_department_id,
        string $new_department_name,
        string $reason,
        string $changed_by
    ): void {
        $history = $connection->prepare(
            'INSERT INTO HRS_RIWAYAT_PENUGASAN_USER (
                RIWAYAT_ID, LAMARAN_ID, OLD_ROLE_AKSES_ID, OLD_ACCOUNT_NAME,
                OLD_DEPARTMENT_ID, OLD_DEPARTMENT_NAME, NEW_ROLE_AKSES_ID, NEW_ACCOUNT_NAME,
                NEW_DEPARTMENT_ID, NEW_DEPARTMENT_NAME, ALASAN, DIUBAH_OLEH, DIBUAT_PADA
            ) VALUES (
                SEQ_HR_USER_ASSIGN.NEXTVAL, :application_id, :old_account_id, :old_account_name,
                :old_department_id, :old_department_name, :new_account_id, :new_account_name,
                :new_department_id, :new_department_name, :reason, :changed_by, CURRENT_TIMESTAMP
            )'
        );
        $history->execute(
            [
                'application_id' => $application_id,
                'old_account_id' => $old_account_id,
                'old_account_name' => '' !== trim( $old_account_name ) ? trim( $old_account_name ) : null,
                'old_department_id' => $old_department_id,
                'old_department_name' => '' !== trim( $old_department_name ) ? trim( $old_department_name ) : null,
                'new_account_id' => $new_account_id,
                'new_account_name' => trim( $new_account_name ),
                'new_department_id' => $new_department_id,
                'new_department_name' => trim( $new_department_name ),
                'reason' => trim( $reason ),
                'changed_by' => trim( $changed_by ),
            ]
        );
    }

    private function insert_hr_interview_note_history(
        PDO $connection,
        string $application_id,
        string $interview_date,
        string $rating,
        string $recommendation,
        string $interviewer,
        string $notes,
        string $department_name,
        int $department_account_id,
        string $department_notes,
        string $aspect_ratings_json,
        string $psychotest_checklist_json
    ): void {
        $history = $connection->prepare(
            'INSERT INTO HRS_RIWAYAT_WAWANCARA_HR (
                RIWAYAT_ID, LAMARAN_ID, TANGGAL_WAWANCARA, NAMA_PEWAWANCARA, PENILAIAN,
                REKOMENDASI, NAMA_DEPARTEMEN_TUJUAN, ROLE_AKSES_ID,
                CATATAN_WAWANCARA, CATATAN_REKOMENDASI, PENILAIAN_ASPEK_JSON,
                CHECKLIST_PSIKOTES_JSON, DIBUAT_PADA
            ) VALUES (
                SEQ_HRH_RIWAYAT.NEXTVAL, :application_id, TO_DATE(:interview_date, \'YYYY-MM-DD\'),
                :interviewer, :rating, :recommendation, :department_name, :account_id,
                :notes, :department_notes, :aspect_ratings_json, :psychotest_checklist_json, CURRENT_TIMESTAMP
            )'
        );
        $history->execute(
            [
                'application_id' => $application_id,
                'interview_date' => $interview_date,
                'interviewer' => trim( $interviewer ),
                'rating' => $rating,
                'recommendation' => $recommendation,
                'department_name' => '' !== trim( $department_name ) ? trim( $department_name ) : null,
                'account_id' => $department_account_id > 0 ? $department_account_id : null,
                'notes' => '' !== trim( $notes ) ? trim( $notes ) : null,
                'department_notes' => '' !== trim( $department_notes ) ? trim( $department_notes ) : null,
                'aspect_ratings_json' => $aspect_ratings_json,
                'psychotest_checklist_json' => $psychotest_checklist_json,
            ]
        );
    }

    public function get_applications(): array {
        $this->last_error = null;
        $evaluation_columns_exist = $this->has_interview_evaluation_columns();
        $hr_aspect_ratings_expression = $evaluation_columns_exist ? 'hr.penilaian_aspek_json' : 'CAST(NULL AS VARCHAR2(1000))';
        $hr_psychotest_checklist_expression = $evaluation_columns_exist ? 'hr.checklist_psikotes_json' : 'CAST(NULL AS VARCHAR2(1000))';
        $user_aspect_ratings_expression = $evaluation_columns_exist ? '(SELECT w.penilaian_aspek_json FROM HRS_HASIL_WAWANCARA_USER w WHERE w.lamaran_id = l.lamaran_id AND ROWNUM = 1)' : 'CAST(NULL AS VARCHAR2(1000))';
        $dept_id_expr = $this->get_vacancy_department_id_expression();
        $user_interview_route_available = $this->has_hr_user_interview_route_columns();
        $user_interview_actor_available = $this->has_user_interview_actor_column();
        $user_interview_mode_expression = $user_interview_route_available ? 'NVL(hr.user_interview_mode, \'DEPARTMENT\')' : '\'DEPARTMENT\'';
        $assigned_department_id_expression = $user_interview_route_available
            ? 'NVL(hr.target_department_id, NVL(assigned_account.departemen_id, ' . $dept_id_expr . '))'
            : 'NVL(assigned_account.departemen_id, ' . $dept_id_expr . ')';
        $user_interview_actor_id_expression = $user_interview_actor_available
            ? '(SELECT w.pewawancara_role_akses_id FROM HRS_HASIL_WAWANCARA_USER w WHERE w.lamaran_id = l.lamaran_id AND ROWNUM = 1)'
            : 'CAST(NULL AS NUMBER)';
        $user_interview_actor_role_expression = $user_interview_actor_available
            ? '(SELECT a.peran FROM HRS_HASIL_WAWANCARA_USER w LEFT JOIN HRS_ROLE_AKSES a ON a.role_akses_id = w.pewawancara_role_akses_id WHERE w.lamaran_id = l.lamaran_id AND ROWNUM = 1)'
            : 'CAST(NULL AS VARCHAR2(30))';
        $psychotest_score_expression = $this->has_psychotest_candidate_score_columns()
            ? '(SELECT MAX(h.nilai) KEEP (DENSE_RANK LAST ORDER BY h.dikumpulkan_pada NULLS FIRST, h.hasil_tes_psikologi NULLS FIRST) FROM HRS_HASIL_TES_PSIKOLOGI h WHERE h.kandidat_id = p.kandidat_id AND h.lamaran_id = l.lamaran_id)'
            : 'CAST(NULL AS NUMBER)';
        $booking_table_available = $this->has_interview_booking_table();
        $scheduled_interviewer_expression = $booking_table_available && $this->has_interview_schedule_interviewer_column()
            ? '(SELECT s.interviewer_name FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'USER\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1)'
            : 'CAST(NULL AS VARCHAR2(100))';
        $booking_fields = $booking_table_available
            ? '(SELECT TO_CHAR(s.schedule_date, \'YYYY-MM-DD\') FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'USER\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1) AS "user_scheduled_interview_date",
               (SELECT s.start_time FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'USER\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1) AS "user_scheduled_interview_time",
               (SELECT s.end_time FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'USER\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1) AS "user_sched_interview_end_time",
               (SELECT s.method FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'USER\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1) AS "user_sched_interview_method",
               (SELECT CASE WHEN s.method = \'ONLINE\' THEN s.platform ELSE s.location END FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'USER\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1) AS "user_sched_interview_location",
               (SELECT s.meeting_link FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'USER\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1) AS "user_scheduled_interview_link",
               ' . $scheduled_interviewer_expression . ' AS "user_scheduled_interviewer",'
            : 'CAST(NULL AS VARCHAR2(10)) AS "user_scheduled_interview_date",
               CAST(NULL AS VARCHAR2(5)) AS "user_scheduled_interview_time",
               CAST(NULL AS VARCHAR2(5)) AS "user_sched_interview_end_time",
               CAST(NULL AS VARCHAR2(10)) AS "user_sched_interview_method",
               CAST(NULL AS VARCHAR2(255)) AS "user_sched_interview_location",
               CAST(NULL AS VARCHAR2(500)) AS "user_scheduled_interview_link",
               CAST(NULL AS VARCHAR2(100)) AS "user_scheduled_interviewer",';
        $user_interview_fields = $this->has_user_interview_application_link()
            ? '(SELECT w.status_seleksi FROM HRS_HASIL_WAWANCARA_USER w WHERE w.lamaran_id = l.lamaran_id AND ROWNUM = 1) AS "user_selection_status",
               (SELECT w.rekomendasi FROM HRS_HASIL_WAWANCARA_USER w WHERE w.lamaran_id = l.lamaran_id AND ROWNUM = 1) AS "user_recommendation",
               (SELECT w.nilai_total FROM HRS_HASIL_WAWANCARA_USER w WHERE w.lamaran_id = l.lamaran_id AND ROWNUM = 1) AS "user_score",
               (SELECT TO_CHAR(w.tanggal_wawancara, \'YYYY-MM-DD\') FROM HRS_HASIL_WAWANCARA_USER w WHERE w.lamaran_id = l.lamaran_id AND ROWNUM = 1) AS "user_interview_date",
               (SELECT w.nama_pewawancara FROM HRS_HASIL_WAWANCARA_USER w WHERE w.lamaran_id = l.lamaran_id AND ROWNUM = 1) AS "user_interviewer",
               (SELECT w.catatan_wawancara FROM HRS_HASIL_WAWANCARA_USER w WHERE w.lamaran_id = l.lamaran_id AND ROWNUM = 1) AS "user_interview_notes",
               ' . $user_aspect_ratings_expression . ' AS "user_aspect_ratings_json",'
            : 'CAST(NULL AS VARCHAR2(255)) AS "user_selection_status",
               CAST(NULL AS VARCHAR2(100)) AS "user_recommendation",
               CAST(NULL AS NUMBER) AS "user_score",
               CAST(NULL AS VARCHAR2(10)) AS "user_interview_date",
               CAST(NULL AS VARCHAR2(255)) AS "user_interviewer",
               CAST(NULL AS VARCHAR2(250)) AS "user_interview_notes",
               CAST(NULL AS VARCHAR2(1000)) AS "user_aspect_ratings_json",';
        $dept_id_expr = $this->get_vacancy_department_id_expression();
        $dept_name_expr = $this->get_vacancy_department_name_expression();
        return $this->fetch_all(
            'SELECT l.lamaran_id AS "id",
                   l.detail_lowongan_id AS "vacancy_id",
                   l.profile_kandidat_id AS "applicant_id",
                   p.kandidat_id AS "candidate_id",
                   l.status_terkini AS "status",
                   l.status_akhir AS "final_status",
                   NVL(l.created_at, l.tanggal_melamar) AS "created_at",
                   NVL(d.judul_pekerjaan, k.judul_pekerjaan) AS "title",
                   NVL(d.lokasi_penempatan, k.nama_dealer) AS "location",
                   k.nama_dealer AS "dealer",
                   d.kategori_kj AS "category",
                   ' . $dept_name_expr . ' AS "department",
                   ' . $dept_id_expr . ' AS "department_id",
                   ' . $user_interview_mode_expression . ' AS "user_interview_mode",
                   ' . $assigned_department_id_expression . ' AS "assigned_department_id",
                   hr.role_akses_id AS "user_interview_assignee_id",
                   hr.status_hasil AS "hr_interview_result",
                   hr.penilaian AS "hr_interview_rating",
                   hr.rekomendasi AS "hr_interview_recommendation",
                   hr.nama_pewawancara AS "hr_interviewer",
                   TO_CHAR(hr.tanggal_wawancara, \'YYYY-MM-DD\') AS "hr_interview_date",
                   hr.catatan_wawancara AS "hr_interview_notes",
                   hr.catatan_rekomendasi AS "hr_department_notes",
                   ' . $hr_aspect_ratings_expression . ' AS "hr_aspect_ratings_json",
                   ' . $hr_psychotest_checklist_expression . ' AS "hr_psychotest_checklist_json",
                   hr.role_akses_id AS "department_account_id",
                   assigned_account.nama_lengkap AS "department_account_name",
                   assigned_account.peran AS "department_account_role",
                   assigned_account.status_akun AS "department_account_status",
                   NVL(assigned_target_department.nama_departemen, hr.nama_departemen_tujuan) AS "assigned_department",
                   NVL(p.nama_lengkap, p.nama_kandidat) AS "applicant_name",
                   NVL(p.email, pkl.email) AS "applicant_email",
                   NVL(p.nomor_hp, p.nomor_telepon) AS "applicant_phone",
                   p.provinsi AS "province",
                   ' . $psychotest_score_expression . ' AS "psychotest_score",
                   ' . $booking_fields . '
                   ' . $user_interview_fields . '
                   ' . $user_interview_actor_id_expression . ' AS "user_interview_actor_id",
                   ' . $user_interview_actor_role_expression . ' AS "user_interview_actor_role",
                   hr.status_hasil AS "hr_result",
                   CASE
                       WHEN UPPER(TRIM(NVL(l.status_akhir, l.status_terkini))) IN (\'DITERIMA\', \'ACCEPTED\', \'LOLOS\', \'DITOLAK\', \'REJECTED\')
                       THEN UPPER(TRIM(NVL(l.status_akhir, l.status_terkini)))
                       ELSE NULL
                   END AS "hr_final_decision",
                   (SELECT MAX(r.tahap_seleksi) KEEP (DENSE_RANK LAST ORDER BY r.tanggal_status, r.riwayat_status_id) FROM HRS_RIWAYAT_STATUS_PELAMAR r WHERE r.lamaran_id = l.lamaran_id) AS "stage"
            FROM HRS_LAMARAN l
            LEFT JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id
            LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id OR k.kolom_pendaftaran_id = l.detail_lowongan_id
            LEFT JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
            LEFT JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id
            LEFT JOIN HRS_HASIL_WAWANCARA_HR hr ON hr.lamaran_id = l.lamaran_id
            LEFT JOIN HRS_ROLE_AKSES assigned_account ON assigned_account.role_akses_id = hr.role_akses_id
            LEFT JOIN HRS_DEPARTEMEN assigned_target_department ON assigned_target_department.departemen_id = ' . $assigned_department_id_expression . '
            ORDER BY NVL(l.created_at, l.tanggal_melamar) DESC, l.lamaran_id DESC'
        );

        foreach ( $rows as &$row ) {
            $row['user_scheduled_interview_end_time'] = $row['user_sched_interview_end_time'] ?? null;
            $row['user_scheduled_interview_method']   = $row['user_sched_interview_method'] ?? null;
            $row['user_scheduled_interview_location'] = $row['user_sched_interview_location'] ?? null;
        }
        unset( $row );

        return $rows;
    }

    /** @return int|null */
    public function get_active_application_count(): ?int {
        $this->last_error = null;
        $rows = $this->fetch_all(
            'SELECT COUNT(*) AS "count"
             FROM HRS_LAMARAN l
             WHERE UPPER(TRIM(NVL(l.status_akhir, l.status_terkini))) NOT IN (
                \'DITERIMA\', \'ACCEPTED\', \'LOLOS\', \'FINAL\', \'COMPLETED\',
                \'DITOLAK\', \'REJECTED\', \'TIDAK DITERIMA\', \'TIDAK_DITERIMA\',
                \'TIDAK LOLOS\', \'TIDAK_LOLOS\', \'TOLAK\'
             )'
        );
        if ( $this->has_error() || empty( $rows[0] ) ) {
            return null;
        }

        return (int) $rows[0]['count'];
    }

    /**
     * @return array{administration: int, psychological_test: int, hr_interview: int, user_interview: int, final: int}|null
     */
    public function get_active_application_stage_counts(): ?array {
        $this->last_error = null;
        $rows = $this->fetch_all(
            'SELECT grouped.status AS "status",
                    grouped.final_status AS "final_status",
                    grouped.stage AS "stage",
                    COUNT(*) AS "count"
             FROM (
                 SELECT l.status_terkini AS status,
                        l.status_akhir AS final_status,
                        (SELECT MAX(r.tahap_seleksi) KEEP (DENSE_RANK LAST ORDER BY r.tanggal_status, r.riwayat_status_id)
                         FROM HRS_RIWAYAT_STATUS_PELAMAR r
                         WHERE r.lamaran_id = l.lamaran_id) AS stage
                 FROM HRS_LAMARAN l
             ) grouped
             GROUP BY grouped.status, grouped.final_status, grouped.stage'
        );
        if ( $this->has_error() ) {
            return null;
        }

        return recruitment_get_active_application_stage_counts( $rows );
    }

    public function get_user_interview_candidates( string $department, int $account_id ): array {
        if ( $account_id < 1 ) {
            return [];
        }

        $this->last_error = null;
        $dept_id_expr = $this->get_vacancy_department_id_expression();
        $dept_name_expr = $this->get_vacancy_department_name_expression();
        $booking_table_available = $this->has_interview_booking_table();
        $has_user_round_history = $this->user_interview_round_history_available();
        $legacy_schedule_date = $has_user_round_history
            ? 'CASE WHEN EXISTS (SELECT 1 FROM HRS_RIWAYAT_WAWANCARA_USER old_result WHERE old_result.lamaran_id = l.lamaran_id) THEN CAST(NULL AS VARCHAR2(10)) ELSE TO_CHAR(j.tanggal_wawancara, \'YYYY-MM-DD\') END'
            : 'TO_CHAR(j.tanggal_wawancara, \'YYYY-MM-DD\')';
        $legacy_schedule_time = $has_user_round_history
            ? 'CASE WHEN EXISTS (SELECT 1 FROM HRS_RIWAYAT_WAWANCARA_USER old_result WHERE old_result.lamaran_id = l.lamaran_id) THEN CAST(NULL AS VARCHAR2(8)) ELSE j.jam_wawancara END'
            : 'j.jam_wawancara';
        $legacy_schedule_method = $has_user_round_history
            ? 'CASE WHEN EXISTS (SELECT 1 FROM HRS_RIWAYAT_WAWANCARA_USER old_result WHERE old_result.lamaran_id = l.lamaran_id) THEN CAST(NULL AS VARCHAR2(100)) ELSE j.metode_wawancara END'
            : 'j.metode_wawancara';
        $legacy_schedule_location = $has_user_round_history
            ? 'CASE WHEN EXISTS (SELECT 1 FROM HRS_RIWAYAT_WAWANCARA_USER old_result WHERE old_result.lamaran_id = l.lamaran_id) THEN CAST(NULL AS VARCHAR2(50)) ELSE j.lokasi_wawancara END'
            : 'j.lokasi_wawancara';
        $scheduled_date_expression = $booking_table_available
            ? 'NVL((SELECT TO_CHAR(s.schedule_date, \'YYYY-MM-DD\') FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'USER\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1), ' . $legacy_schedule_date . ')'
            : $legacy_schedule_date;
        $scheduled_time_expression = $booking_table_available
            ? 'NVL((SELECT s.start_time FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'USER\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1), ' . $legacy_schedule_time . ')'
            : $legacy_schedule_time;
        $scheduled_method_expression = $booking_table_available
            ? 'NVL((SELECT s.method FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'USER\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1), ' . $legacy_schedule_method . ')'
            : $legacy_schedule_method;
        $scheduled_location_expression = $booking_table_available
            ? 'NVL((SELECT CASE WHEN s.method = \'ONLINE\' THEN s.platform ELSE s.location END FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'USER\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1), ' . $legacy_schedule_location . ')'
            : $legacy_schedule_location;
        $scheduled_link_expression = $booking_table_available
            ? '(SELECT s.meeting_link FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'USER\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1)'
            : 'CAST(NULL AS VARCHAR2(500))';
        $scheduled_interviewer_expression = $booking_table_available && $this->has_interview_schedule_interviewer_column()
            ? '(SELECT s.interviewer_name FROM HRS_INTERVIEW_BOOKING b JOIN HRS_INTERVIEW_SCHEDULE s ON s.schedule_id = b.schedule_id WHERE b.lamaran_id = l.lamaran_id AND b.interview_type = \'USER\' AND b.booking_status = \'BOOKED\' AND ROWNUM = 1)'
            : 'CAST(NULL AS VARCHAR2(100))';
        $user_aspect_ratings_expression = $this->has_interview_evaluation_columns()
            ? 'w.penilaian_aspek_json'
            : 'CAST(NULL AS VARCHAR2(1000))';
        $hr_aspect_ratings_expression = $this->has_interview_evaluation_columns()
            ? 'hr.penilaian_aspek_json'
            : 'CAST(NULL AS VARCHAR2(1000))';
        return $this->fetch_all(
            'WITH ranked_schedules AS (
                SELECT j.*,
                       ROW_NUMBER() OVER (PARTITION BY j.kandidat_id ORDER BY j.tanggal_wawancara DESC NULLS LAST, j.jadwal_id DESC) AS row_num
                FROM HRS_JADWAL_KANDIDAT j
            ),
            ranked_results AS (
                SELECT w.*,
                       ROW_NUMBER() OVER (PARTITION BY w.lamaran_id ORDER BY w.hasil_user DESC) AS row_num
                FROM HRS_HASIL_WAWANCARA_USER w
            )
            SELECT l.lamaran_id AS "APPLICATION_ID",
                   p.kandidat_id AS "CANDIDATE_ID",
                   NVL(p.nama_lengkap, p.nama_kandidat) AS "CANDIDATE_NAME",
                   NVL(p.email, pkl.email) AS "CANDIDATE_EMAIL",
                   NVL(p.nomor_hp, p.nomor_telepon) AS "CANDIDATE_PHONE",
                   d.judul_pekerjaan AS "POSITION",
                   NVL(assigned_department.nama_departemen, assigned_account.nama_departemen) AS "DEPARTMENT",
                   NVL(vacancy_department.nama_departemen, ' . $dept_name_expr . ') AS "VACANCY_DEPARTMENT",
                   d.lokasi_penempatan AS "BRANCH",
                   k.nama_dealer AS "DEALER",
                   NVL(NULLIF(TRIM(hr.nama_departemen_tujuan), \'\'), NVL(assigned_department.nama_departemen, assigned_account.nama_departemen)) AS "ASSIGNED_DEPARTMENT",
                   NVL(w.status_seleksi, \'\') AS "INTERVIEW_STATUS",
                   CASE UPPER(TRIM(NVL(l.status_akhir, l.status_terkini)))
                       WHEN \'DITERIMA\' THEN \'Diterima\'
                       WHEN \'ACCEPTED\' THEN \'Diterima\'
                       WHEN \'DITOLAK\' THEN \'Tidak Diterima\'
                       WHEN \'REJECTED\' THEN \'Tidak Diterima\'
                       ELSE \'\'
                   END AS "FINAL_DECISION",
                   j.hasil_hr AS "HR_RESULT",
                   hr.status_hasil AS "HR_INTERVIEW_RESULT",
                   hr.penilaian AS "HR_INTERVIEW_RATING",
                   ' . $hr_aspect_ratings_expression . ' AS "HR_ASPECT_RATINGS_JSON",
                   hr.rekomendasi AS "HR_RECOMMENDATION",
                   hr.nama_pewawancara AS "HR_INTERVIEWER",
                   hr.catatan_wawancara AS "HR_INTERVIEW_NOTES",
                   ' . $scheduled_interviewer_expression . ' AS "SCHEDULED_INTERVIEWER",
                   ' . $scheduled_date_expression . ' AS "INTERVIEW_DATE",
                   ' . $scheduled_time_expression . ' AS "INTERVIEW_TIME",
                   ' . $scheduled_method_expression . ' AS "INTERVIEW_METHOD",
                   ' . $scheduled_location_expression . ' AS "INTERVIEW_LOCATION",
                   ' . $scheduled_link_expression . ' AS "INTERVIEW_LINK",
                   w.nilai_total AS "SCORE",
                   w.rekomendasi AS "REKOMENDASI",
                   w.catatan_wawancara AS "INTERVIEW_NOTES",
                   w.nama_pewawancara AS "INTERVIEWER",
                   TO_CHAR(w.tanggal_wawancara, \'YYYY-MM-DD\') AS "INTERVIEW_RESULT_DATE",
                   TO_CHAR(w.submited_at, \'YYYY-MM-DD HH24:MI:SS\') AS "RESULT_DATE",
                   w.nilai_penampilan AS "SCORE_PRESENTATION",
                   w.nilai_komunikasi AS "SCORE_COMMUNICATION",
                   w.nilai_motivasi AS "SCORE_MOTIVATION",
                   w.nilai_pengalaman AS "SCORE_EXPERIENCE",
                   w.nilai_keterampilan AS "SCORE_KNOWLEDGE",
                   w.nilai_kerjasama AS "SCORE_TEAMWORK",
                   w.nilai_problemsolving AS "SCORE_PROBLEM_SOLVING",
                   w.nilai_adaptasi AS "SCORE_ADAPTABILITY",
                   ' . $user_aspect_ratings_expression . ' AS "USER_ASPECT_RATINGS_JSON",
                   (SELECT MAX(h.nilai) KEEP (DENSE_RANK LAST ORDER BY h.dikumpulkan_pada NULLS FIRST, h.hasil_tes_psikologi NULLS FIRST)
                    FROM HRS_HASIL_TES_PSIKOLOGI h
                    WHERE h.kandidat_id = p.kandidat_id) AS "PSYCHOTEST_SCORE"
            FROM HRS_LAMARAN l
            JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id
            LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id
            JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
            JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id
            JOIN HRS_HASIL_WAWANCARA_HR hr ON hr.lamaran_id = l.lamaran_id
            JOIN HRS_ROLE_AKSES assigned_account ON assigned_account.role_akses_id = hr.role_akses_id
            LEFT JOIN HRS_DEPARTEMEN assigned_department ON assigned_department.departemen_id = assigned_account.departemen_id
            LEFT JOIN HRS_DEPARTEMEN vacancy_department ON vacancy_department.departemen_id = ' . $dept_id_expr . '
            LEFT JOIN ranked_schedules j ON j.kandidat_id = p.kandidat_id AND j.row_num = 1
            LEFT JOIN ranked_results w ON w.lamaran_id = l.lamaran_id AND w.row_num = 1
            WHERE (
                    UPPER(TRIM(l.status_terkini)) = \'INTERVIEW_USER\'
                    OR UPPER(TRIM(l.status_akhir)) IN (\'DITERIMA\', \'ACCEPTED\', \'DITOLAK\', \'REJECTED\')
              )
              AND hr.status_hasil = \'LOLOS\'
              AND hr.role_akses_id = :account_id
              AND assigned_account.peran = \'KEPALA_DEPARTEMEN\'
              AND UPPER(TRIM(assigned_account.status_akun)) = \'ACTIVE\'
            ORDER BY NVL(l.created_at, l.tanggal_melamar) DESC, l.lamaran_id DESC',
            [
                'account_id' => $account_id,
            ]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_user_interview_booking_map( int $department_id ): array {
        if ( $department_id < 1 ) {
            return [];
        }
        $this->last_error = null;
        return $this->fetch_all(
            'SELECT candidate_id AS "CANDIDATE_ID",
                    slot_date AS "INTERVIEW_DATE",
                    start_time AS "INTERVIEW_TIME",
                    method AS "INTERVIEW_METHOD",
                    location AS "INTERVIEW_LOCATION"
             FROM (
                SELECT pkl.KANDIDAT_ID AS candidate_id,
                       TO_CHAR(s.START_AT, \'YYYY-MM-DD\') AS slot_date,
                       TO_CHAR(s.START_AT, \'HH24:MI\') AS start_time,
                       s.METODE_WAWANCARA AS method,
                       CASE WHEN s.METODE_WAWANCARA = \'ONLINE\'
                            THEN s.LOKASI || \' - \' || s.MEETING_URL
                            ELSE s.LOKASI
                       END AS location,
                       ROW_NUMBER() OVER (PARTITION BY pkl.KANDIDAT_ID ORDER BY s.START_AT, b.BOOKING_INTERVIEW_ID) AS row_num
                FROM HRS_BOOKING_INTERVIEW b
                JOIN HRS_SLOT_WAWANCARA s ON s.SLOT_WAWANCARA_ID = b.SLOT_WAWANCARA_ID
                JOIN HRS_LAMARAN l ON l.LAMARAN_ID = b.LAMARAN_ID
                JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.DETAIL_LOWONGAN_ID = l.DETAIL_LOWONGAN_ID
                JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.PROFILE_KANDIDAT_LOGIN = l.PROFILE_KANDIDAT_ID
                WHERE b.JENIS_WAWANCARA = \'INTERVIEW_USER\'
                  AND UPPER(TRIM(b.STATUS_PEMESANAN)) = \'CONFIRMED\'
                  AND s.DEPARTEMEN_ID = :department_id
             )
             WHERE row_num = 1',
            [ 'department_id' => $department_id ]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_user_interview_results( string $department, int $account_id ): array {
        return array_values(
            array_filter(
                $this->get_user_interview_candidates( $department, $account_id ),
                static fn ( array $row ): bool => '' !== trim( (string) ( $row['INTERVIEW_STATUS'] ?? '' ) )
            )
        );
    }

    /**
     * Load applicant details only for a candidate forwarded to this department.
     *
     * @return array{application: array<string, mixed>, profile: array<string, mixed>, answers: array<int, array<string, mixed>>, history: array<int, array<string, mixed>>}|null
     */
    public function get_user_department_candidate_detail( string $application_id, int $account_id ): ?array {
        if ( ! ctype_digit( $application_id ) || '0' === $application_id || $account_id < 1 ) {
            return null;
        }

        $this->last_error = null;
        $dept_id_expr = $this->get_vacancy_department_id_expression();
        $dept_name_expr = $this->get_vacancy_department_name_expression();
        $psychotest_score_expression = $this->has_psychotest_candidate_score_columns()
            ? '(SELECT MAX(h.nilai) KEEP (DENSE_RANK LAST ORDER BY h.dikumpulkan_pada NULLS FIRST, h.hasil_tes_psikologi NULLS FIRST)
               FROM HRS_HASIL_TES_PSIKOLOGI h
               WHERE h.kandidat_id = p.kandidat_id AND h.lamaran_id = l.lamaran_id)'
            : 'CAST(NULL AS NUMBER)';
        $user_aspect_ratings_expression = $this->has_interview_evaluation_columns()
            ? 'w.penilaian_aspek_json'
            : 'CAST(NULL AS VARCHAR2(1000))';
        $rows = $this->fetch_all(
            'SELECT l.lamaran_id AS "application_id",
                    TO_CHAR(NVL(l.created_at, l.tanggal_melamar), \'YYYY-MM-DD HH24:MI:SS\') AS "application_date",
                    l.status_terkini AS "application_status",
                    l.status_akhir AS "final_status",
                    d.judul_pekerjaan AS "position",
                    NVL(vacancy_department.nama_departemen, ' . $dept_name_expr . ') AS "department",
                    d.lokasi_penempatan AS "vacancy_location",
                    k.nama_dealer AS "dealer",
                    p.kandidat_id AS "candidate_id",
                    NVL(p.nama_lengkap, p.nama_kandidat) AS "candidate_name",
                    NVL(p.email, pkl.email) AS "candidate_email",
                    NVL(p.nomor_hp, p.nomor_telepon) AS "candidate_phone",
                    p.jenis_kelamin AS "gender",
                    p.tempat_lahir AS "birth_place",
                    TO_CHAR(p.tanggal_lahir, \'YYYY-MM-DD\') AS "birth_date",
                    p.alamat_domisili AS "address",
                    p.kota AS "city",
                    p.provinsi AS "province",
                    p.pendidikan AS "education",
                    hr.status_hasil AS "hr_interview_result",
                    hr.rekomendasi AS "hr_recommendation",
                    hr.nama_pewawancara AS "hr_interviewer",
                    hr.catatan_wawancara AS "hr_interview_notes",
                    NVL(NULLIF(TRIM(hr.nama_departemen_tujuan), \'\'), NVL(current_department.nama_departemen, current_account.nama_departemen)) AS "assigned_department",
                    current_account.username AS "department_account_username",
                    current_account.email AS "department_account_email",
                    w.status_seleksi AS "user_interview_result",
                    w.rekomendasi AS "user_recommendation",
                    w.nilai_total AS "user_interview_score",
                    w.nama_pewawancara AS "user_interviewer",
                    w.catatan_wawancara AS "user_interview_notes",
                    ' . $user_aspect_ratings_expression . ' AS "user_aspect_ratings_json",
                    TO_CHAR(w.tanggal_wawancara, \'YYYY-MM-DD\') AS "user_interview_date",
                    ' . $psychotest_score_expression . ' AS "psychotest_score",
                    pd.data_profil AS "profile_details"
             FROM HRS_LAMARAN l
             JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id
             LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id
             JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
             JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id
             LEFT JOIN HRS_PROFIL_KANDIDAT_DETAIL pd ON pd.kandidat_id = p.kandidat_id
             JOIN HRS_HASIL_WAWANCARA_HR hr ON hr.lamaran_id = l.lamaran_id
             JOIN HRS_ROLE_AKSES current_account ON current_account.role_akses_id = :account_id
             LEFT JOIN HRS_DEPARTEMEN current_department ON current_department.departemen_id = current_account.departemen_id
             LEFT JOIN HRS_DEPARTEMEN vacancy_department ON vacancy_department.departemen_id = ' . $dept_id_expr . '
             LEFT JOIN HRS_HASIL_WAWANCARA_USER w ON w.lamaran_id = l.lamaran_id
             WHERE l.lamaran_id = :application_id
               AND hr.status_hasil = \'LOLOS\'
               AND hr.role_akses_id = :account_id
               AND current_account.peran = \'KEPALA_DEPARTEMEN\'
               AND UPPER(TRIM(current_account.status_akun)) = \'ACTIVE\'
               AND UPPER(TRIM(NVL(NULLIF(TRIM(hr.nama_departemen_tujuan), \'\'), NVL(current_department.nama_departemen, current_account.nama_departemen)))) = UPPER(TRIM(NVL(current_department.nama_departemen, current_account.nama_departemen)))
               AND ROWNUM = 1',
            [
                'application_id' => $application_id,
                'account_id' => $account_id,
            ]
        );
        if ( empty( $rows[0] ) ) {
            return null;
        }

        $application = $rows[0];
        $decoded_profile_details = $this->decode_applicant_profile_details( $application['profile_details'] ?? '' );
        $profile_details = array_intersect_key(
            $decoded_profile_details,
            array_flip( [ 'education_level', 'institution', 'major', 'gpa', 'graduation_year', 'work_experiences' ] )
        );
        $profile_documents = is_array( $decoded_profile_details['documents'] ?? null ) ? $decoded_profile_details['documents'] : [];
        foreach ( [ 'profile_photo', 'resume' ] as $document_key ) {
            if ( is_array( $profile_documents[ $document_key ] ?? null ) ) {
                $profile_details['documents'][ $document_key ] = $profile_documents[ $document_key ];
            }
        }
        $profile_answers = is_array( $decoded_profile_details['application_answers'] ?? null ) ? $decoded_profile_details['application_answers'] : [];
        $profile_details['application_answers'] = array_intersect_key(
            $profile_answers,
            array_flip(
                array_filter(
                    array_keys( $profile_answers ),
                    static fn ( $key ): bool => is_string( $key ) && 1 === preg_match( '/\Apendidikan_formal_\d+_(?:tingkat|nama_sekolah|program_studi|ipk|tahun_lulus)\z/i', $key )
                )
            )
        );
        unset( $application['profile_details'] );
        $application_id = (string) ( $application['application_id'] ?? '' );

        return [
            'application' => $application,
            'profile' => [
                'name' => (string) ( $application['candidate_name'] ?? '' ),
                'email' => (string) ( $application['candidate_email'] ?? '' ),
                'phone' => (string) ( $application['candidate_phone'] ?? '' ),
                'gender' => (string) ( $application['gender'] ?? '' ),
                'birth_place' => (string) ( $application['birth_place'] ?? '' ),
                'birth_date' => (string) ( $application['birth_date'] ?? '' ),
                'address' => (string) ( $application['address'] ?? '' ),
                'city' => (string) ( $application['city'] ?? '' ),
                'province' => (string) ( $application['province'] ?? '' ),
                'education' => (string) ( $application['education'] ?? '' ),
                'profile_details' => $profile_details,
            ],
            'answers' => '' !== $application_id ? $this->get_department_profile_answers( $this->get_admin_application_answers( $application_id ) ) : [],
            'history' => '' !== $application_id ? $this->get_selection_history( $application_id ) : [],
        ];
    }

    /**
     * @param array<string, mixed> $result
     * @return array{success: bool, error?: string}
     */
    public function save_user_interview_result( int $application_id, int $account_id, array $result ): array {
        $department = '';
        $actor_role = strtoupper( trim( (string) ( $result['actor_role'] ?? 'USER_DEPARTMENT' ) ) );
        $actor_route = self::get_user_interview_route_for_actor_role( $actor_role );
        $routing_mode = is_array( $actor_route ) ? $actor_route['mode'] : '';
        $interviewer = trim( (string) ( $result['interviewer'] ?? '' ) );
        $aspect_ratings = is_array( $result['aspect_ratings'] ?? null ) ? $result['aspect_ratings'] : [];
        $normalized_ratings = self::normalize_interview_aspect_ratings( $aspect_ratings );
        $selection_status = self::USER_INTERVIEW_COMPLETED_STATUS;
        $recommendation = trim( (string) ( $result['recommendation'] ?? '' ) );
        $notes = trim( (string) ( $result['notes'] ?? '' ) );
        $valid_recommendations = [ 'Diterima', 'Dipertimbangkan', 'Tidak Diterima' ];

        if (
            $application_id < 1
            || $account_id < 1
            || ! is_array( $actor_route )
            || '' === $interviewer
            || null === $normalized_ratings
            || ! in_array( $recommendation, $valid_recommendations, true )
        ) {
            return [ 'success' => false, 'error' => 'Data hasil wawancara tidak valid.' ];
        }
        $note_length = function_exists( 'mb_strlen' ) ? mb_strlen( $notes, 'UTF-8' ) : strlen( $notes );
        $interviewer_length = function_exists( 'mb_strlen' ) ? mb_strlen( $interviewer, 'UTF-8' ) : strlen( $interviewer );
        if ( 100 < $interviewer_length ) {
            return [ 'success' => false, 'error' => 'Nama pewawancara maksimal 100 karakter.' ];
        }
        if ( 2000 < $note_length ) {
            return [ 'success' => false, 'error' => 'Catatan wawancara maksimal 2000 karakter.' ];
        }

        if ( ! $this->has_interview_evaluation_columns() ) {
            return [ 'success' => false, 'error' => 'Terapkan migrasi Oracle 025 sebelum menyimpan evaluasi wawancara terstruktur.' ];
        }
        if ( ! $this->has_hr_user_interview_route_columns() || ! $this->has_user_interview_actor_column() ) {
            return [ 'success' => false, 'error' => 'Terapkan migrasi Oracle 028 sebelum menyimpan hasil Wawancara User.' ];
        }

        $score_total = $normalized_ratings['total_score'];
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $schedule_assignment_clause = $this->has_interview_booking_table()
                ? 'AND (
                       EXISTS (
                           SELECT 1
                           FROM HRS_INTERVIEW_BOOKING booking
                           JOIN HRS_INTERVIEW_SCHEDULE booking_schedule ON booking_schedule.schedule_id = booking.schedule_id
                           WHERE booking.lamaran_id = l.lamaran_id
                             AND booking.interview_type = \'USER\'
                             AND booking.booking_status = \'BOOKED\'
                             AND booking_schedule.interview_type = \'USER\'
                       )
                   )'
                : 'AND EXISTS (
                       SELECT 1
                       FROM HRS_JADWAL_KANDIDAT schedule
                       WHERE schedule.kandidat_id = p.kandidat_id
                         AND schedule.tanggal_wawancara IS NOT NULL
                   )';
            $assignment = $connection->prepare(
                'SELECT p.kandidat_id AS "CANDIDATE_ID",
                        NVL(NULLIF(TRIM(hr.nama_departemen_tujuan), \'\'), target_department.nama_departemen) AS "ASSIGNED_DEPARTMENT"
                 FROM HRS_LAMARAN l
                 JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id
                 LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id
                 JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
                 JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id
                 JOIN HRS_HASIL_WAWANCARA_HR hr ON hr.lamaran_id = l.lamaran_id
                 JOIN HRS_ROLE_AKSES current_account ON current_account.role_akses_id = :account_id
                 JOIN HRS_DEPARTEMEN target_department ON target_department.departemen_id = hr.target_department_id
                 WHERE l.lamaran_id = :application_id
                   AND UPPER(TRIM(l.status_terkini)) = \'INTERVIEW_USER\'
                   AND hr.status_hasil = \'LOLOS\'
                   AND hr.role_akses_id = :account_id
                   AND hr.user_interview_mode = :routing_mode
                   AND current_account.peran = :actor_role
                   AND UPPER(TRIM(current_account.status_akun)) = \'ACTIVE\'
                   AND UPPER(TRIM(NVL(NULLIF(TRIM(hr.nama_departemen_tujuan), \'\'), target_department.nama_departemen))) = UPPER(TRIM(target_department.nama_departemen))
                   ' . $schedule_assignment_clause . '
                 FOR UPDATE OF l.status_terkini'
            );
            $assignment->execute(
                [
                    'application_id' => $application_id,
                    'account_id' => $account_id,
                    'routing_mode' => $routing_mode,
                    'actor_role' => $actor_route['oracle_role'],
                ]
            );
            $assignment_row = $assignment->fetch( PDO::FETCH_ASSOC );
            $candidate_id = (int) ( $assignment_row['CANDIDATE_ID'] ?? 0 );
            $department = trim( (string) ( $assignment_row['ASSIGNED_DEPARTMENT'] ?? '' ) );
            if ( $candidate_id < 1 || '' === $department ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Lamaran tidak diberikan kepada akun User Department ini atau tidak lagi dalam tahap wawancara.' ];
            }

            $status_lookup = $connection->prepare(
                'SELECT MAX(status_kandidat_id) FROM HRS_STATUS_KANDIDAT WHERE kandidat_id = :candidate_id AND UPPER(TRIM(nama_departemen)) = UPPER(TRIM(:department_name))'
            );
            $status_lookup->execute( [ 'candidate_id' => $candidate_id, 'department_name' => $department ] );
            $status_candidate_id = $status_lookup->fetchColumn();

            $update = $connection->prepare(
                'UPDATE HRS_HASIL_WAWANCARA_USER
                 SET lamaran_id = :application_id,
                     nama_pewawancara = :interviewer, nilai_total = :total_score,
                     pewawancara_role_akses_id = :actor_account_id,
                     penilaian_aspek_json = :aspect_ratings_json,
                     rekomendasi = :recommendation, catatan_wawancara = :notes,
                     tanggal_wawancara = CURRENT_DATE, submited_at = CURRENT_DATE,
                     status_kandidat_id = :status_candidate_id, status_seleksi = :selection_status,
                     nama_kandidat = (SELECT NVL(p.nama_lengkap, p.nama_kandidat) FROM HRS_PROFIL_KANDIDAT p WHERE p.kandidat_id = :candidate_for_name)
                 WHERE hasil_user = (
                     SELECT MAX(hasil_user) FROM HRS_HASIL_WAWANCARA_USER
                     WHERE lamaran_id = :application_for_update
                 )'
            );
            $parameters = [
                'application_id' => $application_id,
                'actor_account_id' => $account_id,
                'interviewer' => $interviewer,
                'total_score' => $score_total,
                'aspect_ratings_json' => $normalized_ratings['json'],
                'recommendation' => $recommendation,
                'notes' => $notes,
                'status_candidate_id' => $status_candidate_id ? (int) $status_candidate_id : null,
                'selection_status' => $selection_status,
                'candidate_for_name' => $candidate_id,
                'application_for_update' => $application_id,
            ];
            $update->execute( $parameters );
            if ( 0 === $update->rowCount() ) {
                $insert = $connection->prepare(
                    'INSERT INTO HRS_HASIL_WAWANCARA_USER (
                        lamaran_id, kandidat_id, nama_pewawancara, nama_departemen, nilai_penampilan,
                        nilai_komunikasi, nilai_motivasi, nilai_pengalaman, nilai_keterampilan,
                        nilai_kerjasama, nilai_problemsolving, nilai_adaptasi, nilai_total,
                        penilaian_aspek_json, pewawancara_role_akses_id, rekomendasi, catatan_wawancara, tanggal_wawancara, submited_at,
                        status_kandidat_id, status_seleksi, nama_kandidat
                    )
                    SELECT :application_id, p.kandidat_id, :interviewer, :department_name, NULL,
                           NULL, NULL, NULL, NULL, NULL,
                           NULL, NULL, :total_score, :aspect_ratings_json, :actor_account_id, :recommendation,
                           :notes, CURRENT_DATE, CURRENT_DATE, :status_candidate_id,
                           :selection_status, NVL(p.nama_lengkap, p.nama_kandidat)
                    FROM HRS_PROFIL_KANDIDAT p WHERE p.kandidat_id = :candidate_id'
                );
                $insert->execute(
                    [
                        'application_id' => $application_id,
                        'actor_account_id' => $account_id,
                        'interviewer' => $interviewer,
                        'department_name' => $department,
                        'total_score' => $score_total,
                        'aspect_ratings_json' => $normalized_ratings['json'],
                        'recommendation' => $recommendation,
                        'notes' => $notes,
                        'status_candidate_id' => $status_candidate_id ? (int) $status_candidate_id : null,
                        'selection_status' => $selection_status,
                        'candidate_id' => $candidate_id,
                    ]
                );
            }

            $update_candidate_status = $connection->prepare(
                'UPDATE HRS_STATUS_KANDIDAT SET status_kandidat = :selection_status
                 WHERE kandidat_id = :candidate_id
                   AND UPPER(TRIM(nama_departemen)) = UPPER(TRIM(:department_name))'
            );
            $update_candidate_status->execute(
                [
                    'selection_status' => $selection_status,
                    'candidate_id' => $candidate_id,
                    'department_name' => $department,
                ]
            );

            $history = $connection->prepare(
                'INSERT INTO HRS_RIWAYAT_STATUS_PELAMAR (lamaran_id, tahap_seleksi, status_seleksi, tanggal_status, keterangan_pelamar)
                 VALUES (:application_id, \'INTERVIEW_USER\', :selection_status, CURRENT_DATE, :note)'
            );
            $history->execute(
                [
                    'application_id' => $application_id,
                    'selection_status' => $selection_status,
                    'note' => 'Hasil User: ' . $selection_status . '; ' . $recommendation,
                ]
            );
            $connection->commit();
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'User interview result save failed', $exception );
            return [ 'success' => false, 'error' => 'Hasil wawancara gagal disimpan ke Oracle.' ];
        }
    }

    /**
     * Save the HR's final decision, recruitment status, and applicant timeline atomically.
     *
      * @return array{success: bool, error?: string, warning?: string}
     */
    public function save_final_decision( string $application_id, string $decision, ?int $role_access_id = null ): array {
        $decision = strtoupper( trim( $decision ) );
        if ( ! ctype_digit( $application_id ) || '0' === $application_id || ! in_array( $decision, [ 'DITERIMA', 'DITOLAK' ], true ) || ( null !== $role_access_id && $role_access_id < 1 ) ) {
            return [ 'success' => false, 'error' => 'Keputusan akhir tidak valid.' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $candidate_lookup = $connection->prepare(
                'SELECT p.kandidat_id
                 FROM HRS_LAMARAN l
                 JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
                 JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id
                 WHERE l.lamaran_id = :application_id'
            );
            $candidate_lookup->execute( [ 'application_id' => $application_id ] );
            $candidate_id = $candidate_lookup->fetchColumn();
            if ( ! $candidate_id ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Lamaran tidak ditemukan.' ];
            }
            $candidate_lock = $connection->prepare( 'SELECT kandidat_id FROM HRS_PROFIL_KANDIDAT WHERE kandidat_id = :candidate_id FOR UPDATE' );
            $candidate_lock->execute( [ 'candidate_id' => (int) $candidate_id ] );
            if ( ! $candidate_lock->fetchColumn() ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Profil kandidat tidak ditemukan.' ];
            }
            $application = $connection->prepare(
                'SELECT l.lamaran_id AS "application_id", l.detail_lowongan_id AS "vacancy_id",
                        l.status_akhir AS "final_status", p.kandidat_id AS "candidate_id",
                        NVL(p.nama_lengkap, p.nama_kandidat) AS "candidate_name",
                        d.nama_departement AS "department_name",
                        UPPER(TRIM(l.status_terkini)) AS "application_status",
                        CASE WHEN EXISTS (
                            SELECT 1 FROM HRS_HASIL_WAWANCARA_HR h
                            WHERE h.lamaran_id = l.lamaran_id
                              AND UPPER(TRIM(h.status_hasil)) = \'LOLOS\'
                        ) THEN 1 ELSE 0 END AS "hr_passed",
                        (SELECT MAX(w.hasil_user) KEEP (DENSE_RANK LAST ORDER BY w.hasil_user NULLS FIRST) FROM HRS_HASIL_WAWANCARA_USER w
                         WHERE w.lamaran_id = l.lamaran_id) AS "user_result_id",
                        (SELECT MAX(w.status_seleksi) KEEP (DENSE_RANK LAST ORDER BY w.hasil_user NULLS FIRST) FROM HRS_HASIL_WAWANCARA_USER w
                         WHERE w.lamaran_id = l.lamaran_id) AS "user_result_status",
                        (SELECT MAX(w.nilai_total) KEEP (DENSE_RANK LAST ORDER BY w.hasil_user NULLS FIRST) FROM HRS_HASIL_WAWANCARA_USER w
                         WHERE w.lamaran_id = l.lamaran_id) AS "user_score",
                        (SELECT MAX(w.rekomendasi) KEEP (DENSE_RANK LAST ORDER BY w.hasil_user NULLS FIRST) FROM HRS_HASIL_WAWANCARA_USER w
                         WHERE w.lamaran_id = l.lamaran_id) AS "user_recommendation",
                        (SELECT MAX(w.status_seleksi) KEEP (DENSE_RANK LAST ORDER BY w.hasil_user NULLS FIRST) FROM HRS_HASIL_WAWANCARA_USER w
                         WHERE w.lamaran_id = l.lamaran_id) AS "user_selection_status"
                 FROM HRS_LAMARAN l
                 JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id
                 JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
                 JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id
                 WHERE l.lamaran_id = :application_id'
            );
            $application->execute( [ 'application_id' => $application_id ] );
            $candidate = $application->fetch( PDO::FETCH_ASSOC );
            if ( ! $candidate ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Lamaran tidak ditemukan.' ];
            }
            if ( ! in_array( (string) $candidate['application_status'], [ 'INTERVIEW_USER', 'FINAL', 'DITERIMA', 'DITOLAK' ], true ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Keputusan akhir hanya dapat dibuat setelah kandidat mencapai tahap wawancara departemen.' ];
            }
            if ( 1 !== (int) $candidate['hr_passed'] ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Keputusan akhir hanya dapat dibuat setelah kandidat lolos wawancara HR.' ];
            }
            if ( empty( $candidate['user_result_id'] ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Keputusan akhir hanya dapat dibuat setelah hasil wawancara User tersimpan.' ];
            }
            if ( ! in_array( strtoupper( trim( (string) $candidate['user_selection_status'] ) ), [ strtoupper( self::USER_INTERVIEW_COMPLETED_STATUS ), 'LOLOS WAWANCARA USER', 'LOLOS' ], true ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Keputusan akhir hanya dapat dibuat setelah hasil wawancara User tersimpan.' ];
            }

            $application_count = $connection->prepare(
                'SELECT COUNT(*)
                 FROM HRS_LAMARAN l
                 JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
                 JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id
                 JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id
                 WHERE p.kandidat_id = :candidate_id
                   AND UPPER(TRIM(d.nama_departement)) = UPPER(TRIM(:department_name))'
            );
            $application_count->execute(
                [
                    'candidate_id' => (int) $candidate['candidate_id'],
                    'department_name' => (string) $candidate['department_name'],
                ]
            );
            if ( (int) $application_count->fetchColumn() > 1 ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Keputusan belum dapat disimpan karena tabel rekap belum dapat membedakan beberapa lamaran kandidat pada departemen ini.' ];
            }
            if (
                in_array( strtoupper( trim( (string) $candidate['final_status'] ) ), [ 'DITERIMA', 'ACCEPTED', 'LOLOS', 'DITOLAK', 'REJECTED', 'TIDAK DITERIMA', 'TIDAK_DITERIMA', 'TIDAK LOLOS', 'TIDAK_LOLOS' ], true )
                || in_array( strtoupper( trim( (string) $candidate['application_status'] ) ), [ 'DITERIMA', 'ACCEPTED', 'LOLOS', 'DITOLAK', 'REJECTED', 'TIDAK DITERIMA', 'TIDAK_DITERIMA', 'TIDAK LOLOS', 'TIDAK_LOLOS' ], true )
            ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Keputusan akhir untuk lamaran ini sudah ditetapkan.' ];
            }

            $vacancy_id = (string) $candidate['vacancy_id'];
            $vacancy_lock = $connection->prepare(
                'SELECT KOLOM_PENDAFTARAN_ID AS "column_id", JUMLAH_KEBUTUHAN AS "headcount"
                 FROM HRS_DETAIL_INFO_LOWONGAN
                 WHERE DETAIL_LOWONGAN_ID = :vacancy_id
                 FOR UPDATE'
            );
            $vacancy_lock->execute( [ 'vacancy_id' => $vacancy_id ] );
            $vacancy = $vacancy_lock->fetch( PDO::FETCH_ASSOC );
            if ( ! is_array( $vacancy ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Data lowongan untuk lamaran ini tidak ditemukan.' ];
            }

            $headcount = filter_var( $vacancy['headcount'] ?? null, FILTER_VALIDATE_INT );
            $accepted_count = $connection->prepare(
                'SELECT COUNT(*) FROM HRS_LAMARAN
                 WHERE DETAIL_LOWONGAN_ID = :vacancy_id
                   AND LAMARAN_ID <> :application_id
                   AND UPPER(TRIM(NVL(STATUS_AKHIR, STATUS_TERKINI))) IN (\'DITERIMA\', \'ACCEPTED\', \'LOLOS\')'
            );
            $accepted_count->execute(
                [
                    'vacancy_id' => $vacancy_id,
                    'application_id' => $application_id,
                ]
            );
            $accepted_before_decision = (int) $accepted_count->fetchColumn();
            if ( 'DITERIMA' === $decision && ( ! is_int( $headcount ) || 1 > $headcount ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Jumlah kebutuhan lowongan belum diatur. Perbarui data lowongan sebelum menerima kandidat.' ];
            }
            if ( 'DITERIMA' === $decision && $accepted_before_decision >= $headcount ) {
                $column_lock = $connection->prepare(
                    'SELECT KOLOM_PENDAFTARAN_ID
                     FROM HRS_KOLOM_LANDING_PENDAFTARAN
                     WHERE KOLOM_PENDAFTARAN_ID = :column_id
                     FOR UPDATE'
                );
                $column_lock->execute( [ 'column_id' => (string) $vacancy['column_id'] ] );
                if ( false === $column_lock->fetchColumn() ) {
                    throw new RuntimeException( 'The vacancy publication record was not found.' );
                }
                $close_vacancy = $connection->prepare(
                    'UPDATE HRS_KOLOM_LANDING_PENDAFTARAN
                     SET STATUS_KOLOM = 0
                     WHERE KOLOM_PENDAFTARAN_ID = :column_id'
                );
                $close_vacancy->execute( [ 'column_id' => (string) $vacancy['column_id'] ] );
                $connection->commit();
                $wordpress_closed = $this->mark_wordpress_vacancy_filled( $vacancy_id );
                return [
                    'success' => false,
                    'error' => $wordpress_closed
                        ? 'Jumlah kandidat diterima sudah memenuhi kebutuhan lowongan. Keputusan Diterima tidak dapat disimpan.'
                        : 'Lowongan sudah penuh dan dihentikan di Oracle, tetapi status WordPress belum berhasil ditutup.',
                ];
            }

            $existing_decision = $connection->prepare(
                'UPDATE HRS_REKAPAN_KEPUTUSAN_HR
                 SET nama_kandidat = :candidate_name, tanggal_wawancara = CURRENT_DATE,
                     total_nilai = :user_score, rekomendasi_user = :user_recommendation,
                     keputusan_akhir = :decision, total_status_rekomterima = :recommended,
                     diterima_hr = :accepted, menunggu_keputusan = 0,
                     role_akses_id = :role_access_id
                 WHERE rekapan_keputusan_id = (
                     SELECT MAX(rekapan_keputusan_id) FROM HRS_REKAPAN_KEPUTUSAN_HR
                     WHERE kandidat_id = :candidate_for_update
                       AND UPPER(TRIM(nama_departement)) = UPPER(TRIM(:department_for_update))
                 )'
            );
            $accepted = 'DITERIMA' === $decision ? 1 : 0;
            $parameters = [
                'candidate_name' => (string) $candidate['candidate_name'],
                'user_score' => (int) $candidate['user_score'],
                'user_recommendation' => (string) $candidate['user_recommendation'],
                'decision' => $decision,
                'recommended' => $accepted,
                'accepted' => $accepted,
                'role_access_id' => $role_access_id,
                'candidate_for_update' => (int) $candidate['candidate_id'],
                'department_for_update' => (string) $candidate['department_name'],
            ];
            $existing_decision->execute( $parameters );
            if ( 0 === $existing_decision->rowCount() ) {
                $insert_decision = $connection->prepare(
                    'INSERT INTO HRS_REKAPAN_KEPUTUSAN_HR (
                        kandidat_id, nama_kandidat, nama_departement, tanggal_wawancara,
                        total_nilai, rekomendasi_user, keputusan_akhir,
                        total_status_rekomterima, diterima_hr, menunggu_keputusan, role_akses_id
                    ) VALUES (
                        :candidate_id, :candidate_name, :department_name, CURRENT_DATE,
                        :user_score, :user_recommendation, :decision,
                        :recommended, :accepted, 0, :role_access_id
                    )'
                );
                $insert_decision->execute(
                    [
                        'candidate_id' => (int) $candidate['candidate_id'],
                        'candidate_name' => (string) $candidate['candidate_name'],
                        'department_name' => (string) $candidate['department_name'],
                        'user_score' => (int) $candidate['user_score'],
                        'user_recommendation' => (string) $candidate['user_recommendation'],
                        'decision' => $decision,
                        'recommended' => $accepted,
                        'accepted' => $accepted,
                        'role_access_id' => $role_access_id,
                    ]
                );
            }

            $status_update = $connection->prepare(
                'UPDATE HRS_LAMARAN
                 SET status_terkini = :decision, status_akhir = :final_status, updated_at = CURRENT_TIMESTAMP
                 WHERE lamaran_id = :application_id'
            );
            $status_update->execute(
                [
                    'decision' => $decision,
                    'final_status' => $decision,
                    'application_id' => $application_id,
                ]
            );
            if ( 1 !== $status_update->rowCount() ) {
                throw new RuntimeException( 'The application status was not updated.' );
            }

            $history = $connection->prepare(
                'INSERT INTO HRS_RIWAYAT_STATUS_PELAMAR (lamaran_id, tahap_seleksi, status_seleksi, tanggal_status, keterangan_pelamar)
                 VALUES (:application_id, \'FINAL\', :decision, CURRENT_DATE, :note)'
            );
            $history->execute(
                [
                    'application_id' => $application_id,
                    'decision' => $decision,
                    'note' => 'Keputusan akhir HR: ' . ( 'DITERIMA' === $decision ? 'Diterima.' : 'Tidak diterima.' ),
                ]
            );

            $vacancy_filled = is_int( $headcount )
                && ( $accepted_before_decision >= $headcount || ( 'DITERIMA' === $decision && $accepted_before_decision + 1 >= $headcount ) );
            if ( $vacancy_filled ) {
                $column_lock = $connection->prepare(
                    'SELECT KOLOM_PENDAFTARAN_ID
                     FROM HRS_KOLOM_LANDING_PENDAFTARAN
                     WHERE KOLOM_PENDAFTARAN_ID = :column_id
                     FOR UPDATE'
                );
                $column_lock->execute( [ 'column_id' => (string) $vacancy['column_id'] ] );
                if ( false === $column_lock->fetchColumn() ) {
                    throw new RuntimeException( 'The vacancy publication record was not found.' );
                }
                $close_vacancy = $connection->prepare(
                    'UPDATE HRS_KOLOM_LANDING_PENDAFTARAN
                     SET STATUS_KOLOM = 0
                     WHERE KOLOM_PENDAFTARAN_ID = :column_id'
                );
                $close_vacancy->execute( [ 'column_id' => (string) $vacancy['column_id'] ] );
            }
            $connection->commit();
            if ( $vacancy_filled && ! $this->mark_wordpress_vacancy_filled( $vacancy_id ) ) {
                return [
                    'success' => true,
                    'warning' => 'Keputusan dan penutupan lowongan Oracle tersimpan, tetapi status lowongan WordPress belum berhasil ditutup.',
                ];
            }
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Final recruitment decision save failed', $exception );
            return [ 'success' => false, 'error' => 'Keputusan akhir gagal disimpan ke Oracle.' ];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_psychotest_question_bank(): array {
        $questions = [];
        foreach ( $this->load_psychotest_catalog( true, true ) as $test ) {
            // Pauli test is generated dynamically via random number algorithm, exclude from Bank Soal
            if ( 'pauli' === ( $test['test_key'] ?? '' ) ) {
                continue;
            }
            foreach ( $test['questions'] as $question ) {
                $correct_answers = array_values(
                    array_map(
                        static fn ( array $choice ): string => (int) $choice['is_correct'] === 1
                            ? (string) $choice['text']
                            : '',
                        $question['choices']
                    )
                );
                $correct_answers = array_values( array_filter( $correct_answers, static fn ( string $answer ): bool => '' !== $answer ) );
                $questions[] = [
                    'id' => $question['id'],
                    'test_id' => $test['ID'],
                    'test' => $test['test_key'],
                    'subtest' => $test['subtest'] ?? '',
                    'prompt' => 'disc' === $test['test_key'] || 'papi' === $test['test_key']
                        ? implode( "\n", (array) ( $question['items'] ?? [] ) )
                        : $question['prompt'],
                    'image_url' => $question['image_url'] ?? '',
                    'type' => $question['type'],
                    'choices' => array_column( $question['choices'], 'text' ),
                    'choices_data' => $question['choices'],
                    'answer' => implode( ' | ', $correct_answers ),
                    'explanation' => $question['explanation'],
                    'status' => 1 === (int) $question['is_active'] ? 'active' : 'inactive',
                    'updated' => (string) $test['updated_at'],
                    'number' => $question['number'],
                ];
            }
        }
        return $questions;
    }

    /**
     * Create the Pauli test definition and any missing lane records.
     *
     * @return array{success: bool, test_id?: int, lane_count?: int, created_test?: bool, error?: string}
     */
    public function initialize_pauli_question_bank(): array {
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();

            $test_query = $connection->prepare(
                'SELECT TES_PSIKOLOGI_ID AS "id", IS_ACTIVE AS "active" FROM HRS_TES_PSIKOLOGI WHERE UPPER(JUDUL) LIKE :title ORDER BY TES_PSIKOLOGI_ID FOR UPDATE'
            );
            $test_query->execute( [ 'title' => '%PAULI%' ] );
            $tests = $test_query->fetchAll( PDO::FETCH_ASSOC );
            if ( 1 < count( $tests ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Terdapat lebih dari satu definisi tes Pauli di Oracle. Periksa katalog tes terlebih dahulu.' ];
            }

            $created_test = false;
            if ( $tests ) {
                $test_id = absint( $tests[0]['id'] ?? 0 );
                if ( $test_id < 1 ) {
                    $connection->rollBack();
                    return [ 'success' => false, 'error' => 'ID definisi tes Pauli di Oracle tidak valid.' ];
                }
                if ( 1 !== absint( $tests[0]['active'] ?? 0 ) ) {
                    $connection->rollBack();
                    return [ 'success' => false, 'error' => 'Definisi tes Pauli di Oracle tidak aktif. Aktifkan tes melalui pengaturan HR sebelum menyiapkan bank.' ];
                }
            } else {
                $order_query = $connection->query(
                    'SELECT NVL(MAX(URUTAN_TAMPILAN), 0) + 1 FROM HRS_TES_PSIKOLOGI'
                );
                $display_order = absint( $order_query->fetchColumn() );
                $insert_test = $connection->prepare(
                    'INSERT INTO HRS_TES_PSIKOLOGI (JUDUL, PETUNJUK_PENGERJAAN, DURASI_PENGERJAAN, UPDATED_AT, JUMLAH_SOAL, IS_ACTIVE, URUTAN_TAMPILAN, CREATED_AT) VALUES (:title, TO_CLOB(:instructions), :duration, CURRENT_TIMESTAMP, :question_count, 1, :display_order, CURRENT_TIMESTAMP) RETURNING TES_PSIKOLOGI_ID INTO :test_id'
                );
                $test_id = 0;
                $insert_test->bindValue( ':title', 'Tes Koran Pauli', PDO::PARAM_STR );
                $insert_test->bindValue( ':instructions', 'Jumlahkan dua angka yang berurutan pada setiap lajur. Jawaban dapat diisi dengan angka satuan atau hasil penjumlahan penuh.', PDO::PARAM_STR );
                $insert_test->bindValue( ':duration', 60, PDO::PARAM_INT );
                $insert_test->bindValue( ':question_count', 20 * 900, PDO::PARAM_INT );
                $insert_test->bindValue( ':display_order', $display_order, PDO::PARAM_INT );
                $insert_test->bindParam( ':test_id', $test_id, PDO::PARAM_INT | PDO::PARAM_INPUT_OUTPUT, 19 );
                $insert_test->execute();
                if ( $test_id < 1 ) {
                    throw new RuntimeException( 'Oracle did not return a Pauli test ID.' );
                }
                $created_test = true;
            }

            $count_query = $connection->prepare(
                'SELECT COUNT(*) FROM HRS_PERTANYAAN_PSIKOTES WHERE TES_PSIKOLOGI_ID = :test_id'
            );
            $count_query->execute( [ 'test_id' => $test_id ] );
            $lane_count = (int) $count_query->fetchColumn();
            if ( 20 < $lane_count ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Bank Pauli memiliki lebih dari 20 lajur. Periksa urutan dan konfigurasi soal sebelum melanjutkan.' ];
            }

            if ( $lane_count < 20 ) {
                $order_query = $connection->prepare(
                    'SELECT NVL(MAX(DISPLAY_ORDER), 0) + 1 FROM HRS_PERTANYAAN_PSIKOTES WHERE TES_PSIKOLOGI_ID = :test_id'
                );
                $order_query->execute( [ 'test_id' => $test_id ] );
                $display_order = absint( $order_query->fetchColumn() );
                $insert_question = $connection->prepare(
                    'INSERT INTO HRS_PERTANYAAN_PSIKOTES (TES_PSIKOLOGI_ID, TEKS_PERTANYAAN, JENIS_PERTANYAAN, NILAI_PERTANYAAN, DISPLAY_ORDER) VALUES (:test_id, TO_CLOB(:prompt), :question_type, 1, :display_order)'
                );
                while ( $lane_count < 20 ) {
                    $insert_question->execute(
                        [
                            'test_id' => $test_id,
                            'prompt' => sprintf( 'Lajur Pauli %02d', $display_order ),
                            'question_type' => 'NUMERIC',
                            'display_order' => $display_order,
                        ]
                    );
                    $lane_count++;
                    $display_order++;
                }
            }

            $update_test = $connection->prepare(
                'UPDATE HRS_TES_PSIKOLOGI SET DURASI_PENGERJAAN = :duration, JUMLAH_SOAL = :question_count, UPDATED_AT = CURRENT_TIMESTAMP WHERE TES_PSIKOLOGI_ID = :test_id'
            );
            $update_test->execute(
                [
                    'duration' => $lane_count * 3,
                    'question_count' => $lane_count * 900,
                    'test_id' => $test_id,
                ]
            );
            if ( 1 !== $update_test->rowCount() ) {
                throw new RuntimeException( 'Pauli test configuration could not be updated.' );
            }

            $connection->commit();
            return [
                'success' => true,
                'test_id' => $test_id,
                'lane_count' => $lane_count,
                'created_test' => $created_test,
            ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Pauli question bank initialization failed', $exception );
            return [ 'success' => false, 'error' => 'Bank Pauli gagal disiapkan di Oracle. Periksa koneksi dan log server.' ];
        }
    }

    /**
     * Delete a question from the psychotest bank along with its choices.
     *
     * @param int $question_id
     * @return array{success: bool, error?: string}
     */
    public function delete_psychotest_question( int $question_id ): array {
        if ( $question_id < 1 ) {
            return [ 'success' => false, 'error' => 'ID soal tidak valid.' ];
        }
        $existing = $this->find_psychotest_question( $question_id );
        if ( ! $existing ) {
            return [ 'success' => false, 'error' => 'Soal tidak ditemukan.' ];
        }
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();

            $del_choices = $connection->prepare( 'DELETE FROM HRS_JAWABAN_PSIKOTES WHERE PERTANYAAN_PSIKOTES_ID = :question_id' );
            $del_choices->execute( [ 'question_id' => $question_id ] );

            try {
                $del_responses = $connection->prepare( 'DELETE FROM HRS_RESPON_PSIKOTES WHERE PERTANYAAN_PSIKOTES_ID = :question_id' );
                $del_responses->execute( [ 'question_id' => $question_id ] );
            } catch ( Throwable $e ) {
                // Ignore if foreign key restriction or not needed
            }

            $del_question = $connection->prepare(
                $this->normalize_psychotest_question_id_sql( 'DELETE FROM HRS_PERTANYAAN_PSIKOTES WHERE PEERTANYAAN_PSIKOTES_ID = :question_id' )
            );
            $del_question->execute( [ 'question_id' => $question_id ] );

            $test_id = (int) $existing['test_id'];
            if ( $test_id > 0 ) {
                $count_query = $connection->prepare(
                    'SELECT COUNT(*) FROM HRS_PERTANYAAN_PSIKOTES WHERE TES_PSIKOLOGI_ID = :test_id AND IS_ACTIVE = 1'
                );
                $count_query->execute( [ 'test_id' => $test_id ] );
                $question_count = (int) $count_query->fetchColumn();
                $update_test = $connection->prepare(
                    'UPDATE HRS_TES_PSIKOLOGI SET JUMLAH_SOAL = :question_count, UPDATED_AT = CURRENT_TIMESTAMP WHERE TES_PSIKOLOGI_ID = :test_id'
                );
                $update_test->execute( [ 'question_count' => $question_count, 'test_id' => $test_id ] );
            }

            $connection->commit();
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Question deletion failed', $exception );
            return [ 'success' => false, 'error' => 'Soal gagal dihapus dari database.' ];
        }
    }

    /**
     * Toggle the active status of a question in the psychotest bank.
     *
     * @param int $question_id
     * @return array{success: bool, is_active?: int, error?: string}
     */
    public function toggle_psychotest_question_status( int $question_id ): array {
        if ( $question_id < 1 ) {
            return [ 'success' => false, 'error' => 'ID soal tidak valid.' ];
        }
        $existing = $this->find_psychotest_question( $question_id );
        if ( ! $existing ) {
            return [ 'success' => false, 'error' => 'Soal tidak ditemukan.' ];
        }
        $new_status = 1 === (int) $existing['is_active'] ? 0 : 1;
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $stmt = $connection->prepare(
                $this->normalize_psychotest_question_id_sql( 'UPDATE HRS_PERTANYAAN_PSIKOTES SET IS_ACTIVE = :status WHERE PEERTANYAAN_PSIKOTES_ID = :question_id' )
            );
            $stmt->execute( [ 'status' => $new_status, 'question_id' => $question_id ] );

            $test_id = (int) $existing['test_id'];
            if ( $test_id > 0 ) {
                $this->touch_psychotest( $connection, $test_id );
            }

            $connection->commit();
            return [ 'success' => true, 'is_active' => $new_status ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Question status toggle failed', $exception );
            return [ 'success' => false, 'error' => 'Gagal mengubah status soal.' ];
        }
    }

    /**
     * @param array<string, mixed> $question
     * @return array{success: bool, error?: string}
     */
    public function save_iq_question( array $question ): array {
        $question_id = absint( $question['id'] ?? 0 );
        $prompt = trim( (string) ( $question['prompt'] ?? '' ) );
        $image_url = trim( (string) ( $question['image_url'] ?? '' ) );
        $explanation = trim( (string) ( $question['explanation'] ?? '' ) );
        $is_active = ! empty( $question['is_active'] );
        $subtest = sanitize_key( (string) ( $question['subtest'] ?? '' ) );
        $type = sanitize_key( (string) ( $question['type'] ?? '' ) );
        $choices = array_values( array_filter( (array) ( $question['choices'] ?? [] ), static fn ( $choice ): bool => is_string( $choice ) && '' !== trim( $choice ) ) );
        $choice_images = (array) ( $question['choice_images'] ?? [] );
        $answer = trim( (string) ( $question['answer'] ?? '' ) );

        if ( $question_id < 1 || '' === $prompt || 4000 < strlen( $prompt ) || 4000 < strlen( $explanation ) || count( $choices ) < 2 || '' === $answer ) {
            return [ 'success' => false, 'error' => 'Data soal IQ tidak valid. Pastikan prompt, minimal dua opsi, dan kunci terisi.' ];
        }

        $existing = $this->find_psychotest_question( $question_id );
        if ( ! $existing ) {
            return [ 'success' => false, 'error' => 'Soal tidak ditemukan di database.' ];
        }
        if ( ! array_key_exists( 'is_active', $question ) ) {
            $is_active = 1 === (int) $existing['is_active'];
        }

        $answer_values = array_values( array_filter( array_map( 'trim', explode( '|', $answer ) ), static fn ( string $value ): bool => '' !== $value ) );
        if ( ! $answer_values || ( 'multiple_choice' === $type && 1 !== count( $answer_values ) ) ) {
            return [ 'success' => false, 'error' => 'Jawaban benar tidak sesuai dengan tipe soal.' ];
        }

        $correct_indexes = [];
        foreach ( $answer_values as $answer_value ) {
            $matching_index = null;
            if ( ctype_digit( (string) $answer_value ) ) {
                $idx = (int) $answer_value - 1;
                if ( isset( $choices[ $idx ] ) ) {
                    $matching_index = $idx;
                }
            } else {
                foreach ( $choices as $index => $choice ) {
                    if ( $answer_value === (string) $choice || (string) chr( 65 + $index ) === strtoupper( $answer_value ) ) {
                        $matching_index = $index;
                        break;
                    }
                }
            }
            if ( null !== $matching_index && ! in_array( $matching_index, $correct_indexes, true ) ) {
                $correct_indexes[] = $matching_index;
            }
        }
        if ( ! $correct_indexes ) {
            return [ 'success' => false, 'error' => 'Kunci jawaban tidak cocok dengan pilihan yang tersedia.' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();

            $encoded_prompt = '' !== $image_url || '' !== $subtest
                ? wp_json_encode(
                    array_filter( [
                        'prompt' => $prompt,
                        'image_url' => $image_url,
                        'subtest' => $subtest,
                    ] ),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                )
                : $prompt;

            $update_question = $connection->prepare(
                $this->normalize_psychotest_question_id_sql( 'UPDATE HRS_PERTANYAAN_PSIKOTES SET TEKS_PERTANYAAN = TO_CLOB(:prompt), PEMBAHASAN = TO_CLOB(:explanation), IS_ACTIVE = :is_active WHERE PEERTANYAAN_PSIKOTES_ID = :question_id' )
            );
            $update_question->execute(
                [
                    'prompt' => $encoded_prompt,
                    'explanation' => $explanation,
                    'is_active' => $is_active ? 1 : 0,
                    'question_id' => $question_id,
                ]
            );

            // Re-sync choices cleanly
            $del_choice = $connection->prepare( 'DELETE FROM HRS_JAWABAN_PSIKOTES WHERE PERTANYAAN_PSIKOTES_ID = :question_id' );
            $del_choice->execute( [ 'question_id' => $question_id ] );

            $insert_choice = $connection->prepare(
                'INSERT INTO HRS_JAWABAN_PSIKOTES (PERTANYAAN_PSIKOTES_ID, APAKAH_BENAR, URUTAN_TAMPILAN, JAWABAN_TEKS, NILAI, DIJAWAB_PADA) VALUES (:question_id, :is_correct, :display_order, TO_CLOB(:answer_text), :score, CURRENT_TIMESTAMP)'
            );
            foreach ( $choices as $index => $choice ) {
                $c_img = trim( (string) ( $choice_images[ $index ] ?? '' ) );
                $c_text = trim( (string) $choice );
                $c_val = '' !== $c_img
                    ? wp_json_encode( [ 'text' => $c_text, 'image_url' => $c_img ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
                    : $c_text;
                $is_correct = in_array( $index, $correct_indexes, true );
                $insert_choice->execute(
                    [
                        'question_id' => $question_id,
                        'is_correct' => $is_correct ? 1 : 0,
                        'display_order' => $index + 1,
                        'answer_text' => $c_val,
                        'score' => $is_correct ? 1 : 0,
                    ]
                );
            }

            $this->touch_psychotest( $connection, (int) $existing['test_id'] );
            $connection->commit();
            return [ 'success' => true ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => 'Soal atau pilihan jawaban tidak dapat diperbarui.' ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'IQ question update failed', $exception );
            return [ 'success' => false, 'error' => 'Soal IQ gagal disimpan ke Oracle.' ];
        }
    }

    /**
     * @param array<string, mixed> $question
     * @return array{success: bool, error?: string}
     */
    public function save_pauli_question( array $question ): array {
        return $this->save_psychotest_prompt( $question, 'pauli' );
    }

    /**
     * @param array<string, mixed> $question
     * @return array{success: bool, error?: string}
     */
    public function save_personality_question( array $question ): array {
        $test_key = sanitize_key( (string) ( $question['test'] ?? '' ) );
        $items = array_values( array_filter( (array) ( $question['items'] ?? [] ), static fn ( $item ): bool => is_string( $item ) && '' !== trim( $item ) ) );
        $expected_items = 'disc' === $test_key ? 4 : 2;
        if ( ! in_array( $test_key, [ 'disc', 'papi' ], true ) || $expected_items !== count( $items ) ) {
            return [ 'success' => false, 'error' => 'Pernyataan tes kepribadian tidak valid.' ];
        }
        $question['test'] = $test_key;
        $question['prompt'] = wp_json_encode( array_map( 'trim', $items ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        if ( ! is_string( $question['prompt'] ) || 4000 < strlen( $question['prompt'] ) ) {
            return [ 'success' => false, 'error' => 'Pernyataan tes terlalu panjang.' ];
        }
        return $this->save_psychotest_prompt( $question, $test_key );
    }

    /**
     * @param array<string, mixed> $question
     * @return array{success: bool, error?: string}
     */
    public function create_psychotest_question( array $question ): array {
        $test_key = sanitize_key( (string) ( $question['test'] ?? '' ) );
        $subtest = 'iq' === $test_key
            ? ( isset( $question['subtest'] ) && '' !== trim( (string) $question['subtest'] ) ? sanitize_key( (string) $question['subtest'] ) : 'iq_numbers' )
            : ( in_array( $test_key, [ 'disc', 'papi' ], true )
                ? $test_key
                : sanitize_key( (string) ( $question['subtest'] ?? '' ) ) );
        $type = sanitize_key( (string) ( $question['type'] ?? '' ) );
        $prompt = trim( (string) ( $question['prompt'] ?? '' ) );
        $image_url = trim( (string) ( $question['image_url'] ?? '' ) );
        $explanation = trim( (string) ( $question['explanation'] ?? '' ) );
        $is_active = ! array_key_exists( 'is_active', $question ) || ! empty( $question['is_active'] );
        $choices = array_values( array_filter( (array) ( $question['choices'] ?? [] ), static fn ( $choice ): bool => is_string( $choice ) && '' !== trim( $choice ) ) );
        $choice_images = (array) ( $question['choice_images'] ?? [] );
        $items = array_values( array_filter( (array) ( $question['items'] ?? [] ), static fn ( $item ): bool => is_string( $item ) && '' !== trim( $item ) ) );
        $answer = trim( (string) ( $question['answer'] ?? '' ) );

        if ( '' === $prompt || 4000 < strlen( $prompt ) || 4000 < strlen( $explanation ) ) {
            return [ 'success' => false, 'error' => 'Isi soal tidak valid.' ];
        }

        $catalog = $this->load_psychotest_catalog( true );
        if ( $this->has_error() ) {
            return [ 'success' => false, 'error' => 'Bank soal tidak dapat dibaca dari Oracle.' ];
        }
        $iq_subtest_aliases = [
            'iq_numbers'             => 'quantitative_reasoning',
            'quantitative_reasoning' => 'iq_numbers',
            'iq_assembly'            => 'spatial_ability',
            'spatial_ability'        => 'iq_assembly',
            'iq_words'               => 'verbal_analogy',
            'verbal_analogy'         => 'iq_words',
            'iq_abstraction'         => 'inductive_reasoning',
            'inductive_reasoning'    => 'iq_abstraction',
        ];
        $test_id = 0;
        $fallback_test_id = 0;
        foreach ( $catalog as $test ) {
            if ( $test_key !== $test['test_key'] ) {
                continue;
            }
            if ( 0 === $fallback_test_id ) {
                $fallback_test_id = (int) $test['ID'];
            }
            $catalog_subtest = (string) ( $test['subtest'] ?? '' );
            if (
                '' === $subtest
                || $subtest === $catalog_subtest
                || ( isset( $iq_subtest_aliases[ $subtest ] ) && $iq_subtest_aliases[ $subtest ] === $catalog_subtest )
            ) {
                $test_id = (int) $test['ID'];
                break;
            }
        }
        if ( $test_id < 1 ) {
            $test_id = $fallback_test_id;
        }
        if ( $test_id < 1 && ! empty( $catalog[0]['ID'] ) ) {
            $test_id = (int) $catalog[0]['ID'];
        }
        if ( $test_id < 1 ) {
            return [ 'success' => false, 'error' => 'Jenis atau subtes psikotes tidak ditemukan di database.' ];
        }

        $question_type = '';
        $encoded_prompt = '' !== $image_url || '' !== $subtest
            ? wp_json_encode(
                array_filter( [
                    'prompt' => $prompt,
                    'image_url' => $image_url,
                    'subtest' => $subtest,
                ] ),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            )
            : $prompt;
        $correct_indexes = [];
        if ( 'iq' === $test_key || in_array( $test_key, [ 'kognitif', 'verbal_analogy', 'reading_comprehension', 'deductive_reasoning', 'quantitative_reasoning', 'spatial_ability', 'inductive_reasoning' ], true ) ) {
            if ( ! in_array( $type, [ 'multiple_choice', 'multi_select' ], true ) ) {
                $type = 'multiple_choice';
            }
            if ( count( $choices ) < 2 || '' === $answer ) {
                return [ 'success' => false, 'error' => 'Soal tes harus memiliki tipe, minimal dua pilihan, dan jawaban benar.' ];
            }
            $answer_values = array_values( array_filter( array_map( 'trim', explode( '|', $answer ) ), static fn ( string $value ): bool => '' !== $value ) );
            if ( ! $answer_values || ( 'multiple_choice' === $type && 1 !== count( $answer_values ) ) ) {
                return [ 'success' => false, 'error' => 'Jawaban benar tidak sesuai dengan tipe soal.' ];
            }
            foreach ( $answer_values as $answer_value ) {
                $matching_index = null;
                if ( ctype_digit( (string) $answer_value ) ) {
                    $idx = (int) $answer_value - 1;
                    if ( isset( $choices[ $idx ] ) ) {
                        $matching_index = $idx;
                    }
                } else {
                    foreach ( $choices as $index => $choice ) {
                        if ( $answer_value === (string) $choice || (string) chr( 65 + $index ) === strtoupper( $answer_value ) ) {
                            $matching_index = $index;
                            break;
                        }
                    }
                }
                if ( null !== $matching_index && ! in_array( $matching_index, $correct_indexes, true ) ) {
                    $correct_indexes[] = $matching_index;
                }
            }
            if ( ! $correct_indexes ) {
                return [ 'success' => false, 'error' => 'Kunci jawaban harus cocok dengan opsi pilihan.' ];
            }
            $question_type = 'MULTI_SELECT' === strtoupper( $type ) ? 'MULTI_SELECT' : 'MULTIPLE_CHOICE';
        } elseif ( 'pauli' === $test_key ) {
            $question_type = 'NUMERIC';
        } elseif ( in_array( $test_key, [ 'disc', 'papi', 'grit', 'diversity', 'humility', 'integrity' ], true ) ) {
            $expected_items = 'disc' === $test_key ? 4 : ( 'papi' === $test_key ? 2 : count( $items ) );
            if ( $items ) {
                $encoded_prompt = wp_json_encode(
                    array_filter( [
                        'items' => array_map( 'trim', $items ),
                        'image_url' => $image_url,
                        'subtest' => $subtest,
                    ] ),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
            }
            if ( ! is_string( $encoded_prompt ) || 4000 < strlen( $encoded_prompt ) ) {
                return [ 'success' => false, 'error' => 'Pernyataan tes terlalu panjang.' ];
            }
            $question_type = 'PAIRED';
        } else {
            return [ 'success' => false, 'error' => 'Jenis tes tidak valid.' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $order_query = $connection->prepare(
                'SELECT NVL(MAX(DISPLAY_ORDER), 0) + 1 FROM HRS_PERTANYAAN_PSIKOTES WHERE TES_PSIKOLOGI_ID = :test_id'
            );
            $order_query->execute( [ 'test_id' => $test_id ] );
            $display_order = (int) $order_query->fetchColumn();
            $insert_question = $connection->prepare(
                $this->normalize_psychotest_question_id_sql( 'INSERT INTO HRS_PERTANYAAN_PSIKOTES (TES_PSIKOLOGI_ID, TEKS_PERTANYAAN, JENIS_PERTANYAAN, NILAI_PERTANYAAN, DISPLAY_ORDER, PEMBAHASAN, IS_ACTIVE) VALUES (:test_id, TO_CLOB(:prompt), :question_type, 1, :display_order, TO_CLOB(:explanation), :is_active) RETURNING PEERTANYAAN_PSIKOTES_ID INTO :question_id' )
            );
            $question_id = 0;
            $insert_question->bindValue( ':test_id', $test_id, PDO::PARAM_INT );
            $insert_question->bindValue( ':prompt', $encoded_prompt, PDO::PARAM_STR );
            $insert_question->bindValue( ':question_type', $question_type, PDO::PARAM_STR );
            $insert_question->bindValue( ':display_order', $display_order, PDO::PARAM_INT );
            $insert_question->bindValue( ':explanation', $explanation, PDO::PARAM_STR );
            $insert_question->bindValue( ':is_active', $is_active ? 1 : 0, PDO::PARAM_INT );
            $insert_question->bindParam( ':question_id', $question_id, PDO::PARAM_INT | PDO::PARAM_INPUT_OUTPUT, 19 );
            $insert_question->execute();
            if ( $question_id < 1 ) {
                throw new RuntimeException( 'Oracle did not return a psychotest question ID.' );
            }

            if ( $choices && ( 'iq' === $test_key || in_array( $question_type, [ 'MULTIPLE_CHOICE', 'MULTI_SELECT' ], true ) ) ) {
                $insert_choice = $connection->prepare(
                    'INSERT INTO HRS_JAWABAN_PSIKOTES (PERTANYAAN_PSIKOTES_ID, APAKAH_BENAR, URUTAN_TAMPILAN, JAWABAN_TEKS, NILAI, DIJAWAB_PADA) VALUES (:question_id, :is_correct, :display_order, TO_CLOB(:answer_text), :score, CURRENT_TIMESTAMP)'
                );
                foreach ( $choices as $index => $choice ) {
                    $c_img = trim( (string) ( $choice_images[ $index ] ?? '' ) );
                    $c_text = trim( (string) $choice );
                    $c_val = '' !== $c_img
                        ? wp_json_encode( [ 'text' => $c_text, 'image_url' => $c_img ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
                        : $c_text;
                    $is_correct = in_array( $index, $correct_indexes, true );
                    $insert_choice->execute(
                        [
                            'question_id' => $question_id,
                            'is_correct' => $is_correct ? 1 : 0,
                            'display_order' => $index + 1,
                            'answer_text' => $c_val,
                            'score' => $is_correct ? 1 : 0,
                        ]
                    );
                }
            }

            $count_query = $connection->prepare(
                'SELECT COUNT(*) FROM HRS_PERTANYAAN_PSIKOTES WHERE TES_PSIKOLOGI_ID = :test_id AND IS_ACTIVE = 1'
            );
            $count_query->execute( [ 'test_id' => $test_id ] );
            $question_count = (int) $count_query->fetchColumn();
            if ( 'pauli' === $test_key ) {
                $question_count *= 900;
            }
            $update_test = $connection->prepare(
                'UPDATE HRS_TES_PSIKOLOGI SET JUMLAH_SOAL = :question_count, UPDATED_AT = CURRENT_TIMESTAMP WHERE TES_PSIKOLOGI_ID = :test_id'
            );
            $update_test->execute( [ 'question_count' => $question_count, 'test_id' => $test_id ] );
            if ( 1 !== $update_test->rowCount() ) {
                throw new RuntimeException( 'Psychotest question count could not be updated.' );
            }

            $connection->commit();
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Psychotest question creation failed', $exception );
            return [ 'success' => false, 'error' => 'Soal gagal ditambahkan ke bank Oracle.' ];
        }
    }

    /**
     * Create the DISC or PAPI test definition when it does not exist yet.
     *
     * @return array{success: bool, test_id?: int, created_test?: bool, error?: string}
     */
    public function initialize_personality_test_definition( string $test_key, string $title, string $instructions, int $duration ): array {
        $test_key = sanitize_key( $test_key );
        $title = trim( $title );
        $instructions = trim( $instructions );
        if ( ! in_array( $test_key, [ 'disc', 'papi' ], true ) || '' === $title || 255 < strlen( $title )
            || false === stripos( $title, $test_key ) || '' === $instructions || 4000 < strlen( $instructions ) || $duration < 1 ) {
            return [ 'success' => false, 'error' => 'Definisi tes kepribadian tidak valid.' ];
        }

        $test_label = strtoupper( $test_key );
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();

            $test_query = $connection->prepare(
                'SELECT TES_PSIKOLOGI_ID AS "id", IS_ACTIVE AS "active" FROM HRS_TES_PSIKOLOGI WHERE UPPER(JUDUL) LIKE :title ORDER BY TES_PSIKOLOGI_ID FOR UPDATE'
            );
            $test_query->execute( [ 'title' => '%' . $test_label . '%' ] );
            $tests = $test_query->fetchAll( PDO::FETCH_ASSOC );
            if ( 1 < count( $tests ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => sprintf( 'Terdapat lebih dari satu definisi tes %s di Oracle. Periksa katalog tes terlebih dahulu.', $test_label ) ];
            }

            $created_test = false;
            if ( $tests ) {
                $test_id = absint( $tests[0]['id'] ?? 0 );
                if ( $test_id < 1 ) {
                    $connection->rollBack();
                    return [ 'success' => false, 'error' => sprintf( 'ID definisi tes %s di Oracle tidak valid.', $test_label ) ];
                }
                if ( 1 !== absint( $tests[0]['active'] ?? 0 ) ) {
                    $connection->rollBack();
                    return [ 'success' => false, 'error' => sprintf( 'Definisi tes %s di Oracle tidak aktif. Aktifkan tes melalui pengaturan HR sebelum menyiapkan bank.', $test_label ) ];
                }
            } else {
                $order_query = $connection->query(
                    'SELECT NVL(MAX(URUTAN_TAMPILAN), 0) + 1 FROM HRS_TES_PSIKOLOGI'
                );
                $display_order = absint( $order_query->fetchColumn() );
                $insert_test = $connection->prepare(
                    'INSERT INTO HRS_TES_PSIKOLOGI (JUDUL, PETUNJUK_PENGERJAAN, DURASI_PENGERJAAN, UPDATED_AT, JUMLAH_SOAL, IS_ACTIVE, URUTAN_TAMPILAN, CREATED_AT) VALUES (:title, TO_CLOB(:instructions), :duration, CURRENT_TIMESTAMP, 0, 1, :display_order, CURRENT_TIMESTAMP) RETURNING TES_PSIKOLOGI_ID INTO :test_id'
                );
                $test_id = 0;
                $insert_test->bindValue( ':title', $title, PDO::PARAM_STR );
                $insert_test->bindValue( ':instructions', $instructions, PDO::PARAM_STR );
                $insert_test->bindValue( ':duration', $duration, PDO::PARAM_INT );
                $insert_test->bindValue( ':display_order', $display_order, PDO::PARAM_INT );
                $insert_test->bindParam( ':test_id', $test_id, PDO::PARAM_INT | PDO::PARAM_INPUT_OUTPUT, 19 );
                $insert_test->execute();
                if ( $test_id < 1 ) {
                    throw new RuntimeException( 'Oracle did not return a personality test ID.' );
                }
                $created_test = true;
            }

            $connection->commit();
            return [
                'success' => true,
                'test_id' => $test_id,
                'created_test' => $created_test,
            ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( $test_label . ' test definition initialization failed', $exception );
            return [ 'success' => false, 'error' => sprintf( 'Definisi tes %s gagal disiapkan di Oracle. Periksa koneksi dan log server.', $test_label ) ];
        }
    }

    /**
     * @return array{success: bool, test_id?: int, created_test?: bool, error?: string}
     */
    public function initialize_papi_test_definition( string $title, string $instructions, int $duration ): array {
        return $this->initialize_personality_test_definition( 'papi', $title, $instructions, $duration );
    }

    /**
     * Save reviewed DISC or PAPI groups atomically.
     *
     * @param array<int, array{items: array<int, string>}> $questions
     * @return array{success: bool, error?: string}
     */
    public function create_psychotest_questions( string $test_key, array $questions ): array {
        if ( 'iq' === $test_key ) {
            return $this->create_iq_psychotest_questions( $questions );
        }
        if ( ! in_array( $test_key, [ 'disc', 'papi' ], true ) ) {
            return [ 'success' => false, 'error' => 'Impor hanya mendukung IQ, DISC, dan PAPI Kostick.' ];
        }

        $expected_items = 'disc' === $test_key ? 4 : 2;
        if ( ! $questions || self::MAX_PSYCHOTEST_IMPORT_QUESTIONS < count( $questions ) ) {
            return [ 'success' => false, 'error' => sprintf( 'Jumlah grup soal harus antara 1 sampai %d.', self::MAX_PSYCHOTEST_IMPORT_QUESTIONS ) ];
        }

        $encoded_questions = [];
        foreach ( $questions as $question ) {
            $items = $question['items'] ?? null;
            if ( ! is_array( $items ) || $expected_items !== count( $items ) ) {
                return [ 'success' => false, 'error' => sprintf( 'Setiap grup %s harus memiliki tepat %d pernyataan.', strtoupper( $test_key ), $expected_items ) ];
            }
            $items = array_values(
                array_map(
                    static fn ( $item ): string => is_scalar( $item ) ? trim( (string) $item ) : '',
                    $items
                )
            );
            if ( in_array( '', $items, true ) ) {
                return [ 'success' => false, 'error' => 'Pernyataan tidak boleh kosong.' ];
            }
            $encoded = wp_json_encode( $items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
            if ( ! is_string( $encoded ) || 4000 < strlen( $encoded ) ) {
                return [ 'success' => false, 'error' => 'Satu grup pernyataan melebihi batas panjang soal.' ];
            }
            $encoded_questions[] = $encoded;
        }

        $test_id = 0;
        foreach ( $this->load_psychotest_catalog() as $test ) {
            if ( $test_key === ( $test['test_key'] ?? '' ) ) {
                $test_id = (int) ( $test['ID'] ?? 0 );
                break;
            }
        }
        if ( $test_id < 1 ) {
            return [ 'success' => false, 'error' => 'Jenis tes tidak ditemukan di Oracle.' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $order_query = $connection->prepare(
                'SELECT NVL(MAX(DISPLAY_ORDER), 0) + 1 FROM HRS_PERTANYAAN_PSIKOTES WHERE TES_PSIKOLOGI_ID = :test_id'
            );
            $order_query->execute( [ 'test_id' => $test_id ] );
            $display_order = (int) $order_query->fetchColumn();
            $insert_question = $connection->prepare(
                $this->normalize_psychotest_question_id_sql( 'INSERT INTO HRS_PERTANYAAN_PSIKOTES (TES_PSIKOLOGI_ID, TEKS_PERTANYAAN, JENIS_PERTANYAAN, NILAI_PERTANYAAN, DISPLAY_ORDER, PEMBAHASAN, IS_ACTIVE) VALUES (:test_id, TO_CLOB(:prompt), :question_type, 1, :display_order, NULL, 1) RETURNING PEERTANYAAN_PSIKOTES_ID INTO :question_id' )
            );
            foreach ( $encoded_questions as $encoded_prompt ) {
                $question_id = 0;
                $insert_question->bindValue( ':test_id', $test_id, PDO::PARAM_INT );
                $insert_question->bindValue( ':prompt', $encoded_prompt, PDO::PARAM_STR );
                $insert_question->bindValue( ':question_type', 'PAIRED', PDO::PARAM_STR );
                $insert_question->bindValue( ':display_order', $display_order, PDO::PARAM_INT );
                $insert_question->bindParam( ':question_id', $question_id, PDO::PARAM_INT | PDO::PARAM_INPUT_OUTPUT, 19 );
                $insert_question->execute();
                if ( $question_id < 1 ) {
                    throw new RuntimeException( 'Oracle did not return a psychotest question ID.' );
                }
                $display_order++;
            }

            $count_query = $connection->prepare(
                'SELECT COUNT(*) FROM HRS_PERTANYAAN_PSIKOTES WHERE TES_PSIKOLOGI_ID = :test_id AND IS_ACTIVE = 1'
            );
            $count_query->execute( [ 'test_id' => $test_id ] );
            $update_test = $connection->prepare(
                'UPDATE HRS_TES_PSIKOLOGI SET JUMLAH_SOAL = :question_count, UPDATED_AT = CURRENT_TIMESTAMP WHERE TES_PSIKOLOGI_ID = :test_id'
            );
            $update_test->execute(
                [
                    'question_count' => (int) $count_query->fetchColumn(),
                    'test_id' => $test_id,
                ]
            );
            if ( 1 !== $update_test->rowCount() ) {
                throw new RuntimeException( 'Psychotest question count could not be updated.' );
            }

            $connection->commit();
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Psychotest question batch creation failed', $exception );
            return [ 'success' => false, 'error' => 'Soal gagal disimpan ke bank Oracle. Tidak ada perubahan batch yang disimpan.' ];
        }
    }

    /**
     * Save reviewed IQ questions atomically across their selected subtests.
     *
     * @param array<int, array<string, mixed>> $questions
     * @return array{success: bool, error?: string}
     */
    private function create_iq_psychotest_questions( array $questions ): array {
        $allowed_subtests = [ 'iq_numbers', 'iq_assembly', 'iq_words', 'iq_abstraction' ];
        if ( ! $questions || self::MAX_PSYCHOTEST_IMPORT_QUESTIONS < count( $questions ) ) {
            return [ 'success' => false, 'error' => sprintf( 'Jumlah soal IQ harus antara 1 sampai %d.', self::MAX_PSYCHOTEST_IMPORT_QUESTIONS ) ];
        }

        $tests_by_subtest = [];
        foreach ( $this->load_psychotest_catalog() as $test ) {
            if ( 'iq' === ( $test['test_key'] ?? '' ) && in_array( $test['subtest'] ?? '', $allowed_subtests, true ) ) {
                $tests_by_subtest[ $test['subtest'] ] = (int) $test['ID'];
            }
        }
        if ( $this->has_error() ) {
            return [ 'success' => false, 'error' => 'Bank soal IQ tidak dapat dibaca dari Oracle.' ];
        }

        $normalized_questions = [];
        foreach ( $questions as $question ) {
            $subtest = sanitize_key( (string) ( $question['subtest'] ?? '' ) );
            $prompt = trim( (string) ( $question['prompt'] ?? '' ) );
            $choices = array_values( array_map(
                static fn ( $choice ): string => is_scalar( $choice ) ? trim( (string) $choice ) : '',
                (array) ( $question['choices'] ?? [] )
            ) );
            $type = sanitize_key( (string) ( $question['type'] ?? '' ) );
            $answer_values = array_values( array_filter(
                array_map( 'trim', explode( '|', (string) ( $question['answer'] ?? '' ) ) ),
                static fn ( string $answer ): bool => '' !== $answer
            ) );
            if ( ! in_array( $subtest, $allowed_subtests, true ) || empty( $tests_by_subtest[ $subtest ] )
                || '' === $prompt || 4000 < strlen( $prompt )
                || 2 > count( $choices ) || 6 < count( $choices ) || in_array( '', $choices, true )
                || ! in_array( $type, [ 'multiple_choice', 'multi_select' ], true )
                || ! $answer_values || 2 < count( $answer_values )
                || ( 'multiple_choice' === $type && 1 !== count( $answer_values ) )
                || ( 'multi_select' === $type && 2 > count( $answer_values ) ) ) {
                return [ 'success' => false, 'error' => 'Soal IQ harus memiliki subtes, pertanyaan, 2–6 pilihan, dan kunci jawaban yang valid.' ];
            }
            $correct_indexes = [];
            foreach ( $answer_values as $answer ) {
                if ( ! ctype_digit( $answer ) || (int) $answer < 1 || (int) $answer > count( $choices )
                    || in_array( (int) $answer - 1, $correct_indexes, true ) ) {
                    return [ 'success' => false, 'error' => 'Kunci jawaban IQ harus menunjuk pilihan yang tersedia tanpa duplikasi.' ];
                }
                $correct_indexes[] = (int) $answer - 1;
            }
            $normalized_questions[] = [
                'test_id' => $tests_by_subtest[ $subtest ],
                'prompt' => $prompt,
                'choices' => $choices,
                'type' => $type,
                'correct_indexes' => $correct_indexes,
            ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $display_orders = [];
            $insert_choice = $connection->prepare(
                'INSERT INTO HRS_JAWABAN_PSIKOTES (PERTANYAAN_PSIKOTES_ID, APAKAH_BENAR, URUTAN_TAMPILAN, JAWABAN_TEKS, NILAI, DIJAWAB_PADA) VALUES (:question_id, :is_correct, :display_order, TO_CLOB(:answer_text), :score, CURRENT_TIMESTAMP)'
            );
            foreach ( $normalized_questions as $question ) {
                $test_id = $question['test_id'];
                if ( ! isset( $display_orders[ $test_id ] ) ) {
                    $order_query = $connection->prepare(
                        'SELECT NVL(MAX(DISPLAY_ORDER), 0) + 1 FROM HRS_PERTANYAAN_PSIKOTES WHERE TES_PSIKOLOGI_ID = :test_id'
                    );
                    $order_query->execute( [ 'test_id' => $test_id ] );
                    $display_orders[ $test_id ] = (int) $order_query->fetchColumn();
                }
                $insert_question = $connection->prepare(
                    $this->normalize_psychotest_question_id_sql( 'INSERT INTO HRS_PERTANYAAN_PSIKOTES (TES_PSIKOLOGI_ID, TEKS_PERTANYAAN, JENIS_PERTANYAAN, NILAI_PERTANYAAN, DISPLAY_ORDER, PEMBAHASAN, IS_ACTIVE) VALUES (:test_id, TO_CLOB(:prompt), :question_type, 1, :display_order, NULL, 1) RETURNING PEERTANYAAN_PSIKOTES_ID INTO :question_id' )
                );
                $question_id = 0;
                $insert_question->bindValue( ':test_id', $test_id, PDO::PARAM_INT );
                $insert_question->bindValue( ':prompt', $question['prompt'], PDO::PARAM_STR );
                $insert_question->bindValue( ':question_type', 'multi_select' === $question['type'] ? 'MULTI_SELECT' : 'MULTIPLE_CHOICE', PDO::PARAM_STR );
                $insert_question->bindValue( ':display_order', $display_orders[ $test_id ], PDO::PARAM_INT );
                $insert_question->bindParam( ':question_id', $question_id, PDO::PARAM_INT | PDO::PARAM_INPUT_OUTPUT, 19 );
                $insert_question->execute();
                if ( $question_id < 1 ) {
                    throw new RuntimeException( 'Oracle did not return an IQ question ID.' );
                }
                foreach ( $question['choices'] as $index => $choice ) {
                    $is_correct = in_array( $index, $question['correct_indexes'], true );
                    $insert_choice->execute(
                        [
                            'question_id' => $question_id,
                            'is_correct' => $is_correct ? 1 : 0,
                            'display_order' => $index + 1,
                            'answer_text' => $choice,
                            'score' => $is_correct ? 1 : 0,
                        ]
                    );
                }
                $display_orders[ $test_id ]++;
            }

            $update_test = $connection->prepare(
                'UPDATE HRS_TES_PSIKOLOGI SET JUMLAH_SOAL = :question_count, UPDATED_AT = CURRENT_TIMESTAMP WHERE TES_PSIKOLOGI_ID = :test_id'
            );
            foreach ( array_keys( $display_orders ) as $test_id ) {
                $count_query = $connection->prepare(
                    'SELECT COUNT(*) FROM HRS_PERTANYAAN_PSIKOTES WHERE TES_PSIKOLOGI_ID = :test_id AND IS_ACTIVE = 1'
                );
                $count_query->execute( [ 'test_id' => $test_id ] );
                $update_test->execute(
                    [
                        'question_count' => (int) $count_query->fetchColumn(),
                        'test_id' => $test_id,
                    ]
                );
                if ( 1 !== $update_test->rowCount() ) {
                    throw new RuntimeException( 'IQ question count could not be updated.' );
                }
            }

            $connection->commit();
            return [ 'success' => true ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'IQ question batch creation failed', $exception );
            return [ 'success' => false, 'error' => 'Soal IQ gagal disimpan ke bank Oracle. Tidak ada perubahan batch yang disimpan.' ];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_iq_assessment( bool $include_inactive_questions = false ): array {
        $tests = array_values( array_filter( $this->load_psychotest_catalog( false, $include_inactive_questions, 'iq' ), static fn ( array $test ): bool => 'iq' === $test['test_key'] ) );
        usort( $tests, static fn ( array $first, array $second ): int => $first['order'] <=> $second['order'] );
        return $this->strip_psychotest_question_metadata( $tests );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_pauli_assessment( bool $include_inactive_questions = false ): array {
        $tests = array_values( array_filter( $this->load_psychotest_catalog( false, $include_inactive_questions ), static fn ( array $test ): bool => 'pauli' === $test['test_key'] ) );
        if ( isset( $tests[0] ) ) {
            $tests[0]['QUESTION_COUNT'] = (int) $tests[0]['QUESTION_COUNT'] > 0
                ? (int) $tests[0]['QUESTION_COUNT']
                : count( $tests[0]['questions'] ) * 900;
        }
        return $this->strip_psychotest_question_metadata( $tests );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function get_personality_assessments( bool $include_inactive = false, bool $include_inactive_questions = false ): array {
        $assessments = [];
        foreach ( $this->load_psychotest_catalog( $include_inactive, $include_inactive_questions ) as $test ) {
            if ( in_array( $test['test_key'], [ 'disc', 'papi' ], true ) ) {
                $assessments[ $test['test_key'] ] = $test;
            }
        }
        return $this->strip_psychotest_question_metadata( $assessments );
    }

    /**
     * @param array<int, int> $response_ids
     * @return array<string, mixed>
     */
    public function get_personality_assessment_record( int $test_id, int $result_id, array $response_ids ): array {
        if ( $test_id < 1 ) {
            return [ 'success' => false, 'error' => 'Jenis tes tidak valid.' ];
        }
        $responses = [];
        $response_ids = array_values( array_unique( array_filter( array_map( 'absint', $response_ids ) ) ) );
        if ( $response_ids || $result_id > 0 ) {
            $placeholders = [];
            $parameters = [ 'test_id' => $test_id ];
            foreach ( $response_ids as $index => $response_id ) {
                $placeholder = 'response_' . $index;
                $placeholders[] = ':' . $placeholder;
                $parameters[ $placeholder ] = $response_id;
            }
            $response_filters = [];
            if ( $response_ids ) {
                $response_filters[] = 'r.RESPON_PSIKOTES_ID IN (' . implode( ', ', $placeholders ) . ')';
            }
            if ( $result_id > 0 ) {
                $response_filters[] = 'r.HASIL_TES_PSIKOLOGI_ID = :result_id';
                $parameters['result_id'] = $result_id;
            }
            $responses = $this->fetch_all(
                'SELECT r.RESPON_PSIKOTES_ID AS "id", r.PERTANYAAN_PSIKOTES_ID AS "question_id", r.HASIL AS "result", r.TEKS_JAWABAN AS "answer", r.NILAI_DIPEROLEH AS "score", TO_CHAR(r.DIJAWAB_PADA, \'YYYY-MM-DD HH24:MI:SS\') AS "answered_at" FROM HRS_RESPON_PSIKOTES r JOIN HRS_PERTANYAAN_PSIKOTES q ON q.PEERTANYAAN_PSIKOTES_ID = r.PERTANYAAN_PSIKOTES_ID WHERE q.TES_PSIKOLOGI_ID = :test_id AND (' . implode( ' OR ', $response_filters ) . ') ORDER BY q.DISPLAY_ORDER, r.RESPON_PSIKOTES_ID',
                $parameters
            );
        }
        $result = [];
        if ( $result_id > 0 ) {
            $rows = $this->fetch_all(
                'SELECT HASIL_TES_PSIKOLOGI AS "id", NILAI AS "score", TO_CHAR(MULAI_PADA, \'YYYY-MM-DD HH24:MI:SS\') AS "started_at", TO_CHAR(DIKUMPULKAN_PADA, \'YYYY-MM-DD HH24:MI:SS\') AS "completed_at" FROM HRS_HASIL_TES_PSIKOLOGI WHERE HASIL_TES_PSIKOLOGI = :result_id AND TES_PSIKOLOGI_ID = :test_id',
                [ 'result_id' => $result_id, 'test_id' => $test_id ]
            );
            $result = $rows[0] ?? [];
        }
        if ( $this->has_error() ) {
            return [ 'success' => false, 'error' => 'Data hasil tes tidak dapat dibaca dari Oracle.' ];
        }
        return [ 'success' => true, 'responses' => $responses, 'result' => $result ];
    }

    public function create_proctoring_session(
        int $candidate_id,
        string $session_id,
        ?int $application_id = null,
        string $consent_version = 'proctoring-v1'
    ): bool {
        if ( $candidate_id < 1 || ! preg_match( '/\A[a-f0-9]{64}\z/', $session_id ) ) {
            return false;
        }
        if ( null !== $application_id && $application_id < 1 ) {
            return false;
        }
        if ( ! preg_match( '/\Aproctoring-v[1-9][0-9]*\z/', $consent_version ) ) {
            return false;
        }

        $this->last_error = null;
        try {
            $statement = $this->get_connection()->prepare(
                'MERGE INTO HRS_PSY_PROCTOR_SESSIONS target
                 USING (SELECT :session_id AS session_id, :candidate_id AS candidate_id,
                               :application_id AS application_id FROM DUAL) source
                 ON (target.SESSION_ID = source.session_id)
                 WHEN MATCHED THEN UPDATE SET target.CONSENT_VERSION = :matched_consent_version,
                     target.APPLICATION_ID = source.application_id,
                     target.CONSENT_AT = CURRENT_TIMESTAMP,
                     target.RETENTION_UNTIL = CASE
                         WHEN target.COMPLETED_AT IS NOT NULL THEN target.RETENTION_UNTIL
                         ELSE GREATEST(target.RETENTION_UNTIL, ADD_MONTHS(CURRENT_TIMESTAMP, 12))
                     END,
                     target.UPDATED_AT = CURRENT_TIMESTAMP
                     WHERE target.KANDIDAT_ID = source.candidate_id AND target.RETENTION_UNTIL > CURRENT_TIMESTAMP
                 WHEN NOT MATCHED THEN INSERT (SESSION_ID, KANDIDAT_ID, APPLICATION_ID, CONSENT_VERSION, IDENTITY_STATUS, CREATED_AT, RETENTION_UNTIL, UPDATED_AT)
                     VALUES (source.session_id, source.candidate_id, source.application_id, :insert_consent_version, \'PENDING\', CURRENT_TIMESTAMP, ADD_MONTHS(CURRENT_TIMESTAMP, 12), CURRENT_TIMESTAMP)'
            );
            $statement->execute(
                [
                    'session_id' => $session_id,
                    'candidate_id' => $candidate_id,
                    'application_id' => $application_id,
                    'matched_consent_version' => $consent_version,
                    'insert_consent_version' => $consent_version,
                ]
            );
            $rows = $this->fetch_all(
                'SELECT SESSION_ID FROM HRS_PSY_PROCTOR_SESSIONS
                 WHERE SESSION_ID = :session_id AND KANDIDAT_ID = :candidate_id
                   AND RETENTION_UNTIL > CURRENT_TIMESTAMP',
                [ 'session_id' => $session_id, 'candidate_id' => $candidate_id ]
            );
            return ! $this->has_error() && ! empty( $rows );
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_oracle_failure( 'Psychotest proctoring consent save failed', $exception );
            return false;
        }
    }

    /** @return array<string, mixed>|null */
    public function get_proctoring_session( int $candidate_id, string $session_id ): ?array {
        if ( $candidate_id < 1 || ! preg_match( '/\A[a-f0-9]{64}\z/', $session_id ) ) {
            return null;
        }
        $this->last_error = null;
        $rows = $this->fetch_all(
            'SELECT SESSION_ID AS "session_id", KANDIDAT_ID AS "candidate_id", APPLICATION_ID AS "application_id",
                    CONSENT_VERSION AS "consent_version", IDENTITY_STATUS AS "identity_status",
                    TO_CHAR(CONSENT_AT, \'YYYY-MM-DD HH24:MI:SS\') AS "consent_at",
                    TO_CHAR(RETENTION_UNTIL, \'YYYY-MM-DD HH24:MI:SS\') AS "retention_until"
             FROM HRS_PSY_PROCTOR_SESSIONS
             WHERE SESSION_ID = :session_id AND KANDIDAT_ID = :candidate_id
               AND RETENTION_UNTIL > CURRENT_TIMESTAMP',
            [ 'session_id' => $session_id, 'candidate_id' => $candidate_id ]
        );
        return $rows[0] ?? null;
    }

    public function ensure_sequence_synced( string $seq_name, string $table_name, string $pk_col ): void {
        try {
            $conn = $this->get_connection();
            $max_id = (int) $conn->query( "SELECT NVL(MAX($pk_col), 0) FROM $table_name" )->fetchColumn();
            if ( $max_id > 0 ) {
                $curr = (int) $conn->query( "SELECT {$seq_name}.NEXTVAL FROM DUAL" )->fetchColumn();
                $target = $max_id + 1;
                if ( $curr < $target ) {
                    $diff = $target - $curr;
                    $conn->exec( "ALTER SEQUENCE {$seq_name} INCREMENT BY $diff" );
                    $conn->query( "SELECT {$seq_name}.NEXTVAL FROM DUAL" )->fetchColumn();
                    $conn->exec( "ALTER SEQUENCE {$seq_name} INCREMENT BY 1" );
                }
            }
        } catch ( Throwable $exception ) {
            // Silently ignore if insufficient permissions or during non-DDL restricted operations
        }
    }

    public function save_proctoring_identity(
        int $candidate_id,
        string $session_id,
        ?string $file_key,
        bool $manual_review,
        ?string $client_ip = null,
        ?string $client_user_agent = null
    ): bool {
        if ( $candidate_id < 1 || ! preg_match( '/\A[a-f0-9]{64}\z/', $session_id )
            || ( null !== $file_key && ! preg_match( '/\A[a-f0-9]{32}\.jpg\z/', $file_key ) )
            || ( null === $file_key && ! $manual_review )
            || ( null !== $client_ip && false === filter_var( $client_ip, FILTER_VALIDATE_IP ) )
            || ( null !== $client_user_agent && strlen( $client_user_agent ) > 512 ) ) {
            return false;
        }

        $this->last_error = null;
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $lock = $connection->prepare(
                'SELECT IDENTITY_STATUS FROM HRS_PSY_PROCTOR_SESSIONS
                 WHERE SESSION_ID = :session_id AND KANDIDAT_ID = :candidate_id
                   AND RETENTION_UNTIL > CURRENT_TIMESTAMP FOR UPDATE'
            );
            $lock->execute( [ 'session_id' => $session_id, 'candidate_id' => $candidate_id ] );
            $current_status = $lock->fetchColumn();
            if ( false === $current_status ) {
                $insert = $connection->prepare(
                    'INSERT INTO HRS_PSY_PROCTOR_SESSIONS (SESSION_ID, KANDIDAT_ID, CONSENT_VERSION, IDENTITY_STATUS, CREATED_AT, RETENTION_UNTIL, UPDATED_AT)
                     VALUES (:session_id, :candidate_id, \'proctoring-v2\', :identity_status, CURRENT_TIMESTAMP, ADD_MONTHS(CURRENT_TIMESTAMP, 12), CURRENT_TIMESTAMP)'
                );
                $insert->execute(
                    [
                        'session_id' => $session_id,
                        'candidate_id' => $candidate_id,
                        'identity_status' => $manual_review ? 'MANUAL_REVIEW' : 'CAPTURED',
                    ]
                );
            } else {
                $update = $connection->prepare(
                    'UPDATE HRS_PSY_PROCTOR_SESSIONS SET IDENTITY_STATUS = :identity_status, UPDATED_AT = CURRENT_TIMESTAMP
                     WHERE SESSION_ID = :session_id AND KANDIDAT_ID = :candidate_id'
                );
                $update->execute(
                    [
                        'identity_status' => $manual_review ? 'MANUAL_REVIEW' : 'CAPTURED',
                        'session_id' => $session_id,
                        'candidate_id' => $candidate_id,
                    ]
                );
            }
            $event = $connection->prepare(
                'INSERT INTO HRS_PSY_PROCTOR_EVENTS
                    (SESSION_ID, EVENT_TYPE, FILE_KEY, ASSESSMENT_STAGE, CLIENT_IP, CLIENT_USER_AGENT, EVENT_AT)
                 VALUES (:session_id, :event_type, :file_key, \'preparation\', :client_ip, :client_user_agent, CURRENT_TIMESTAMP)'
            );
            $event_params = [
                'session_id' => $session_id,
                'event_type' => $manual_review ? 'MANUAL_IDENTITY' : 'IDENTITY_CAPTURE',
                'file_key' => $file_key,
                'client_ip' => $client_ip,
                'client_user_agent' => $client_user_agent,
            ];
            try {
                $event->execute( $event_params );
            } catch ( PDOException $event_ex ) {
                if ( false !== strpos( $event_ex->getMessage(), 'PK_HRS_PSY_PROCTOR_EVENT' ) || false !== strpos( $event_ex->getMessage(), 'ORA-00001' ) ) {
                    $this->ensure_sequence_synced( 'S_HRS_PSY_PROCTOR_EVENTS', 'HRS_PSY_PROCTOR_EVENTS', 'EVENT_ID' );
                    $event->execute( $event_params );
                } else {
                    throw $event_ex;
                }
            }
            $connection->commit();
            return true;
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Psychotest identity evidence save failed', $exception );
            return false;
        }
    }

    /**
     * Store one unique incident event and its optional private image.
     *
     * @param array<string, mixed> $rule
     * @return array{success: bool, captured: bool, warning_level?: string|null, severity?: string, repeat_count?: int, error?: string}
     */
    public function save_proctoring_event(
        int $candidate_id,
        string $session_id,
        string $event_type,
        ?string $file_key,
        string $assessment_stage,
        string $event_token,
        ?string $client_ip = null,
        ?string $client_user_agent = null,
        int $detection_duration_ms = 0,
        ?float $detection_confidence = null,
        array $rule = []
    ): array {
        $allowed_types = [
            'TAB_HIDDEN',
            'TAB_VISIBLE',
            'CAMERA_STOPPED',
            'CAMERA_UNAVAILABLE',
            'FACE_NOT_DETECTED',
            'MULTIPLE_FACES',
            'FACE_TURNED_AWAY',
            'FACE_DETECTION_UNAVAILABLE',
            'MICROPHONE_AVAILABLE',
            'MICROPHONE_UNAVAILABLE',
        ];
        $allowed_stages = [ 'iq', 'pauli', 'disc', 'papi' ];
        $capture_types = [ 'TAB_HIDDEN', 'CAMERA_STOPPED', 'FACE_NOT_DETECTED', 'MULTIPLE_FACES', 'FACE_TURNED_AWAY' ];
        $violation_types = [ 'CAMERA_STOPPED', 'FACE_NOT_DETECTED', 'MULTIPLE_FACES', 'FACE_TURNED_AWAY' ];
        $is_violation = in_array( $event_type, $violation_types, true );
        if ( $candidate_id < 1 || ! preg_match( '/\A[a-f0-9]{64}\z/', $session_id )
            || ! in_array( $event_type, $allowed_types, true )
            || ! in_array( $assessment_stage, $allowed_stages, true )
            || ! preg_match( '/\A[a-f0-9-]{36}\z/', $event_token )
            || $detection_duration_ms < 0 || 3600000 < $detection_duration_ms
            || ( null !== $detection_confidence && ( ! is_finite( $detection_confidence ) || 0 > $detection_confidence || 1 < $detection_confidence ) )
            || ( $is_violation && (
                $detection_duration_ms < 1
                || ! isset( $rule['threshold_ms'], $rule['confidence_threshold'], $rule['cooldown_ms'], $rule['repeat_warning_count'], $rule['repeat_warning_window_ms'], $rule['repeat_serious_count'], $rule['repeat_serious_window_ms'], $rule['severity'] )
                || $detection_duration_ms < absint( $rule['threshold_ms'] )
                || ( null !== $detection_confidence && $detection_confidence < (float) $rule['confidence_threshold'] )
            ) )
            || ( null !== $client_ip && false === filter_var( $client_ip, FILTER_VALIDATE_IP ) )
            || ( null !== $client_user_agent && strlen( $client_user_agent ) > 512 )
            || ( null !== $file_key && ( ! preg_match( '/\A[a-f0-9]{32}\.jpg\z/', $file_key )
                || ! in_array( $event_type, $capture_types, true ) ) ) ) {
            return [ 'success' => false, 'captured' => false ];
        }

        $this->last_error = null;
        $columns = $this->get_proctoring_report_columns();
        $required_lifecycle_columns = [
            'detection_duration_ms',
            'detection_confidence',
            'severity',
            'repeat_count',
            'warning_level',
            'warning_at',
            'review_status',
        ];
        if ( null === $columns || array_diff( $required_lifecycle_columns, array_keys( array_filter( $columns ) ) ) ) {
            error_log( 'Recruitment Oracle schema warning: Migration 023 is required before proctoring violation events can be saved.' );
            return [ 'success' => false, 'captured' => false, 'error' => 'schema_unavailable' ];
        }
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $lock = $connection->prepare(
                'SELECT SESSION_ID FROM HRS_PSY_PROCTOR_SESSIONS
                 WHERE SESSION_ID = :session_id AND KANDIDAT_ID = :candidate_id
                   AND RETENTION_UNTIL > CURRENT_TIMESTAMP FOR UPDATE'
            );
            $lock->execute( [ 'session_id' => $session_id, 'candidate_id' => $candidate_id ] );
            if ( false === $lock->fetchColumn() ) {
                throw new RuntimeException( 'Proctoring session was not found.' );
            }
            $existing_event = $connection->prepare(
                'SELECT SESSION_ID, FILE_KEY, SEVERITY, REPEAT_COUNT, WARNING_LEVEL
                 FROM HRS_PSY_PROCTOR_EVENTS
                 WHERE EVENT_TOKEN = :event_token'
            );
            $existing_event->execute( [ 'event_token' => $event_token ] );
            $existing = $existing_event->fetch( PDO::FETCH_ASSOC );
            if ( false !== $existing ) {
                $connection->commit();
                return [
                    'success' => hash_equals( $session_id, (string) $existing['SESSION_ID'] ),
                    'captured' => false,
                    'warning_level' => $existing['WARNING_LEVEL'] ?? null,
                    'severity' => (string) ( $existing['SEVERITY'] ?? '' ),
                    'repeat_count' => absint( $existing['REPEAT_COUNT'] ?? 0 ),
                ];
            }

            $severity = $is_violation && in_array( $rule['severity'], [ 'warning', 'repeated', 'serious' ], true )
                ? (string) $rule['severity']
                : '';
            $repeat_count = $is_violation ? 1 : 0;
            $warning_level = null;
            if ( $is_violation ) {
                $warning_window_seconds = max( 1, (int) ceil( (int) $rule['repeat_warning_window_ms'] / 1000 ) );
                $serious_window_seconds = max( 1, (int) ceil( (int) $rule['repeat_serious_window_ms'] / 1000 ) );
                $history = $connection->prepare(
                    'SELECT
                        SUM(CASE WHEN EVENT_AT >= CURRENT_TIMESTAMP - NUMTODSINTERVAL(:warning_window, \'SECOND\') THEN 1 ELSE 0 END) AS "warning_count",
                        SUM(CASE WHEN EVENT_AT >= CURRENT_TIMESTAMP - NUMTODSINTERVAL(:serious_window, \'SECOND\') THEN 1 ELSE 0 END) AS "serious_count"
                     FROM HRS_PSY_PROCTOR_EVENTS
                     WHERE SESSION_ID = :session_id AND EVENT_TYPE = :event_type
                       AND DETECTION_DURATION_MS IS NOT NULL
                       AND EVENT_AT >= CURRENT_TIMESTAMP - NUMTODSINTERVAL(:max_window, \'SECOND\')'
                );
                $history->execute(
                    [
                        'warning_window' => $warning_window_seconds,
                        'serious_window' => $serious_window_seconds,
                        'session_id' => $session_id,
                        'event_type' => $event_type,
                        'max_window' => max( $warning_window_seconds, $serious_window_seconds ),
                    ]
                );
                $counts = $history->fetch( PDO::FETCH_ASSOC ) ?: [];
                $warning_count = 1 + absint( $counts['warning_count'] ?? 0 );
                $serious_count = 1 + absint( $counts['serious_count'] ?? 0 );
                if ( $serious_count >= absint( $rule['repeat_serious_count'] ) ) {
                    $severity = 'serious';
                    $repeat_count = $serious_count;
                } elseif ( $warning_count >= absint( $rule['repeat_warning_count'] ) ) {
                    if ( 'warning' === $severity ) {
                        $severity = 'repeated';
                    }
                    $repeat_count = $warning_count;
                }

                $last_warning = $connection->prepare(
                    'SELECT * FROM (
                         SELECT WARNING_LEVEL,
                                CASE WHEN WARNING_AT <= CURRENT_TIMESTAMP - NUMTODSINTERVAL(:cooldown_seconds, \'SECOND\')
                                     THEN 1 ELSE 0 END AS "cooldown_elapsed"
                         FROM HRS_PSY_PROCTOR_EVENTS
                         WHERE SESSION_ID = :session_id AND EVENT_TYPE = :event_type
                           AND WARNING_AT IS NOT NULL AND WARNING_LEVEL IS NOT NULL
                         ORDER BY WARNING_AT DESC
                     ) WHERE ROWNUM = 1'
                );
                $last_warning->execute(
                    [
                        'cooldown_seconds' => (int) ceil( absint( $rule['cooldown_ms'] ) / 1000 ),
                        'session_id' => $session_id,
                        'event_type' => $event_type,
                    ]
                );
                $previous_warning = $last_warning->fetch( PDO::FETCH_ASSOC );
                $severity_rank = [ 'warning' => 1, 'repeated' => 2, 'serious' => 3 ];
                $warning_level = false === $previous_warning
                    || ! empty( $previous_warning['cooldown_elapsed'] )
                    || ( $severity_rank[ $severity ] ?? 0 ) > ( $severity_rank[ (string) $previous_warning['WARNING_LEVEL'] ] ?? 0 )
                    ? $severity
                    : null;
            }

            $captured = null !== $file_key;
            $event = $connection->prepare(
                'INSERT INTO HRS_PSY_PROCTOR_EVENTS
                    (SESSION_ID, EVENT_TYPE, FILE_KEY, ASSESSMENT_STAGE, EVENT_TOKEN, CLIENT_IP, CLIENT_USER_AGENT,
                     DETECTION_DURATION_MS, DETECTION_CONFIDENCE, SEVERITY, REPEAT_COUNT, WARNING_LEVEL, WARNING_AT,
                     REVIEW_STATUS, EVENT_AT)
                 VALUES (:session_id, :event_type, :file_key, :assessment_stage, :event_token, :client_ip, :client_user_agent,
                         :detection_duration_ms, :detection_confidence, :severity, :repeat_count, :warning_level_value,
                         CASE WHEN :warning_level_check IS NULL THEN NULL ELSE CURRENT_TIMESTAMP END,
                         :review_status, CURRENT_TIMESTAMP)'
            );
            $event_params = [
                'session_id' => $session_id,
                'event_type' => $event_type,
                'file_key' => $file_key,
                'assessment_stage' => $assessment_stage,
                'event_token' => $event_token,
                'client_ip' => $client_ip,
                'client_user_agent' => $client_user_agent,
                'detection_duration_ms' => $is_violation ? $detection_duration_ms : ( 0 < $detection_duration_ms ? $detection_duration_ms : null ),
                'detection_confidence' => $detection_confidence,
                'severity' => $is_violation ? $severity : null,
                'repeat_count' => $is_violation ? $repeat_count : null,
                'warning_level_value' => $warning_level,
                'warning_level_check' => $warning_level,
                'review_status' => $is_violation ? 'PENDING' : 'NOT_APPLICABLE',
            ];
            try {
                $event->execute( $event_params );
            } catch ( PDOException $event_ex ) {
                if ( false !== strpos( $event_ex->getMessage(), 'PK_HRS_PSY_PROCTOR_EVENT' ) || false !== strpos( $event_ex->getMessage(), 'ORA-00001' ) ) {
                    $this->ensure_sequence_synced( 'S_HRS_PSY_PROCTOR_EVENTS', 'HRS_PSY_PROCTOR_EVENTS', 'EVENT_ID' );
                    $event->execute( $event_params );
                } else {
                    throw $event_ex;
                }
            }
            $connection->commit();
            return [
                'success' => true,
                'captured' => $captured,
                'warning_level' => $warning_level,
                'severity' => $severity,
                'repeat_count' => $repeat_count,
            ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Psychotest proctoring event save failed', $exception );
            return [ 'success' => false, 'captured' => false ];
        }
    }

    public function update_proctoring_event_review(
        int $candidate_id,
        string $session_id,
        int $event_id,
        int $reviewer_user_id,
        string $review_status,
        string $review_note
    ): bool {
        $note_length = function_exists( 'mb_strlen' ) ? mb_strlen( $review_note, 'UTF-8' ) : strlen( $review_note );
        if (
            $candidate_id < 1
            || $event_id < 1
            || $reviewer_user_id < 1
            || ! preg_match( '/\A[a-f0-9]{64}\z/', $session_id )
            || ! in_array( $review_status, [ 'CONFIRMED', 'DISMISSED' ], true )
            || 1000 < $note_length
        ) {
            return false;
        }

        $columns = $this->get_proctoring_report_columns();
        if ( null === $columns || ! $columns['review_status'] || ! $columns['reviewed_by']
            || ! $columns['reviewed_at'] || ! $columns['review_note'] ) {
            error_log( 'Recruitment Oracle schema warning: Migration 023 is required before event review can be saved.' );
            return false;
        }

        $this->last_error = null;
        try {
            $statement = $this->get_connection()->prepare(
                'UPDATE HRS_PSY_PROCTOR_EVENTS
                 SET REVIEW_STATUS = :review_status, REVIEWED_BY = :reviewer_user_id,
                     REVIEWED_AT = CURRENT_TIMESTAMP, REVIEW_NOTE = :review_note
                 WHERE EVENT_ID = :event_id AND SESSION_ID = :session_id
                   AND DETECTION_DURATION_MS IS NOT NULL AND REVIEW_STATUS = \'PENDING\'
                   AND EXISTS (
                       SELECT 1 FROM HRS_PSY_PROCTOR_SESSIONS s
                       WHERE s.SESSION_ID = HRS_PSY_PROCTOR_EVENTS.SESSION_ID
                         AND s.KANDIDAT_ID = :candidate_id
                         AND s.RETENTION_UNTIL > CURRENT_TIMESTAMP
                   )'
            );
            $statement->execute(
                [
                    'review_status' => $review_status,
                    'reviewer_user_id' => $reviewer_user_id,
                    'review_note' => '' === $review_note ? null : $review_note,
                    'event_id' => $event_id,
                    'session_id' => $session_id,
                    'candidate_id' => $candidate_id,
                ]
            );
            return 1 === $statement->rowCount();
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_oracle_failure( 'Psychotest proctoring event review failed', $exception );
            return false;
        }
    }

    public function mark_proctoring_completed( int $candidate_id, string $session_id ): bool {
        if ( $candidate_id < 1 || ! preg_match( '/\A[a-f0-9]{64}\z/', $session_id ) ) {
            return false;
        }
        $this->last_error = null;
        try {
            $statement = $this->get_connection()->prepare(
                'UPDATE HRS_PSY_PROCTOR_SESSIONS
                 SET COMPLETED_AT = COALESCE(COMPLETED_AT, CURRENT_TIMESTAMP),
                     RETENTION_UNTIL = ADD_MONTHS(COALESCE(COMPLETED_AT, CURRENT_TIMESTAMP), 12),
                     UPDATED_AT = CURRENT_TIMESTAMP
                 WHERE SESSION_ID = :session_id AND KANDIDAT_ID = :candidate_id
                   AND RETENTION_UNTIL > CURRENT_TIMESTAMP'
            );
            $statement->execute( [ 'session_id' => $session_id, 'candidate_id' => $candidate_id ] );
            return 1 === $statement->rowCount();
        } catch ( PDOException | RuntimeException $exception ) {
            $this->log_oracle_failure( 'Psychotest proctoring retention update failed', $exception );
            return false;
        }
    }

    /**
     * @param array<int, int> $candidate_ids
     * @return array{sessions: array<int, array<string, mixed>>, events: array<int, array<string, mixed>>}
     */
    public function get_proctoring_reports( array $candidate_ids ): array {
        $candidate_ids = array_values( array_unique( array_filter( array_map( 'absint', $candidate_ids ) ) ) );
        if ( ! $candidate_ids ) {
            return [ 'sessions' => [], 'events' => [] ];
        }
        $this->last_error = null;
        $columns = $this->get_proctoring_report_columns();
        if ( null === $columns ) {
            return [ 'sessions' => [], 'events' => [] ];
        }
        $session_application_id_column = $columns['application_id']
            ? 'APPLICATION_ID'
            : 'CAST(NULL AS NUMBER(19,0))';
        $application_id_column = $columns['application_id']
            ? 's.APPLICATION_ID'
            : 'CAST(NULL AS NUMBER(19,0))';
        $assessment_stage_column = $columns['assessment_stage']
            ? 'e.ASSESSMENT_STAGE'
            : 'CAST(NULL AS VARCHAR2(16))';
        $client_ip_column = $columns['client_ip']
            ? 'e.CLIENT_IP'
            : 'CAST(NULL AS VARCHAR2(45))';
        $client_user_agent_column = $columns['client_user_agent']
            ? 'e.CLIENT_USER_AGENT'
            : 'CAST(NULL AS VARCHAR2(512))';
        $duration_column = $columns['detection_duration_ms']
            ? 'e.DETECTION_DURATION_MS'
            : 'CAST(NULL AS NUMBER(10,0))';
        $confidence_column = $columns['detection_confidence']
            ? 'e.DETECTION_CONFIDENCE'
            : 'CAST(NULL AS NUMBER(6,5))';
        $severity_column = $columns['severity']
            ? 'e.SEVERITY'
            : 'CAST(NULL AS VARCHAR2(16))';
        $repeat_count_column = $columns['repeat_count']
            ? 'e.REPEAT_COUNT'
            : 'CAST(NULL AS NUMBER(5,0))';
        $warning_level_column = $columns['warning_level']
            ? 'e.WARNING_LEVEL'
            : 'CAST(NULL AS VARCHAR2(16))';
        $review_status_column = $columns['review_status']
            ? 'e.REVIEW_STATUS'
            : '\'NOT_APPLICABLE\'';
        $reviewed_by_column = $columns['reviewed_by']
            ? 'e.REVIEWED_BY'
            : 'CAST(NULL AS NUMBER(19,0))';
        $reviewed_at_column = $columns['reviewed_at']
            ? 'TO_CHAR(e.REVIEWED_AT, \'YYYY-MM-DD HH24:MI:SS\')'
            : 'CAST(NULL AS VARCHAR2(19))';
        $review_note_column = $columns['review_note']
            ? 'e.REVIEW_NOTE'
            : 'CAST(NULL AS VARCHAR2(1000))';
        $placeholders = [];
        $parameters = [];
        foreach ( $candidate_ids as $index => $candidate_id ) {
            $key = 'candidate_' . $index;
            $placeholders[] = ':' . $key;
            $parameters[ $key ] = $candidate_id;
        }
        $in_clause = implode( ', ', $placeholders );
        $sessions = $this->fetch_all(
            'SELECT SESSION_ID AS "session_id", KANDIDAT_ID AS "candidate_id",
                    ' . $session_application_id_column . ' AS "application_id", IDENTITY_STATUS AS "identity_status",
                    TO_CHAR(CREATED_AT, \'YYYY-MM-DD HH24:MI:SS\') AS "created_at",
                    TO_CHAR(COMPLETED_AT, \'YYYY-MM-DD HH24:MI:SS\') AS "completed_at",
                    TO_CHAR(RETENTION_UNTIL, \'YYYY-MM-DD HH24:MI:SS\') AS "retention_until"
             FROM HRS_PSY_PROCTOR_SESSIONS
             WHERE KANDIDAT_ID IN (' . $in_clause . ') AND RETENTION_UNTIL > CURRENT_TIMESTAMP',
            $parameters
        );
        $events = $this->fetch_all(
            'SELECT e.EVENT_ID AS "event_id", e.SESSION_ID AS "session_id", s.KANDIDAT_ID AS "candidate_id",
                    ' . $application_id_column . ' AS "application_id", ' . $assessment_stage_column . ' AS "assessment_stage",
                    e.EVENT_TYPE AS "event_type", e.FILE_KEY AS "file_key",
                    ' . $duration_column . ' AS "detection_duration_ms",
                    ' . $confidence_column . ' AS "detection_confidence",
                    ' . $severity_column . ' AS "severity",
                    ' . $repeat_count_column . ' AS "repeat_count",
                    ' . $warning_level_column . ' AS "warning_level",
                    ' . $review_status_column . ' AS "review_status",
                    ' . $reviewed_by_column . ' AS "reviewed_by",
                    ' . $reviewed_at_column . ' AS "reviewed_at",
                    ' . $review_note_column . ' AS "review_note",
                    ' . $client_ip_column . ' AS "client_ip", ' . $client_user_agent_column . ' AS "client_user_agent",
                    e.ACTOR_USER_ID AS "actor_user_id", e.TARGET_EVENT_ID AS "target_event_id",
                    TO_CHAR(e.EVENT_AT, \'YYYY-MM-DD HH24:MI:SS\') AS "event_at"
             FROM HRS_PSY_PROCTOR_EVENTS e
             JOIN HRS_PSY_PROCTOR_SESSIONS s ON s.SESSION_ID = e.SESSION_ID
             WHERE s.KANDIDAT_ID IN (' . $in_clause . ') AND s.RETENTION_UNTIL > CURRENT_TIMESTAMP
             ORDER BY e.EVENT_AT DESC',
            $parameters
        );
        return [ 'sessions' => $sessions, 'events' => $events ];
    }

    /**
     * @return array{session: array<string, mixed>, events: array<int, array<string, mixed>>}|null
     */
    public function get_proctoring_report( int $candidate_id, string $session_id ): ?array {
        if ( $candidate_id < 1 || ! preg_match( '/\A[a-f0-9]{64}\z/', $session_id ) ) {
            return null;
        }
        $this->last_error = null;
        $columns = $this->get_proctoring_report_columns();
        if ( null === $columns ) {
            return null;
        }
        $application_id_column = $columns['application_id']
            ? 's.APPLICATION_ID'
            : 'CAST(NULL AS NUMBER(19,0))';
        $assessment_stage_column = $columns['assessment_stage']
            ? 'ASSESSMENT_STAGE'
            : 'CAST(NULL AS VARCHAR2(16))';
        $client_ip_column = $columns['client_ip']
            ? 'CLIENT_IP'
            : 'CAST(NULL AS VARCHAR2(45))';
        $client_user_agent_column = $columns['client_user_agent']
            ? 'CLIENT_USER_AGENT'
            : 'CAST(NULL AS VARCHAR2(512))';
        $duration_column = $columns['detection_duration_ms']
            ? 'DETECTION_DURATION_MS'
            : 'CAST(NULL AS NUMBER(10,0))';
        $confidence_column = $columns['detection_confidence']
            ? 'DETECTION_CONFIDENCE'
            : 'CAST(NULL AS NUMBER(6,5))';
        $severity_column = $columns['severity']
            ? 'SEVERITY'
            : 'CAST(NULL AS VARCHAR2(16))';
        $repeat_count_column = $columns['repeat_count']
            ? 'REPEAT_COUNT'
            : 'CAST(NULL AS NUMBER(5,0))';
        $warning_level_column = $columns['warning_level']
            ? 'WARNING_LEVEL'
            : 'CAST(NULL AS VARCHAR2(16))';
        $warning_at_column = $columns['warning_at']
            ? 'TO_CHAR(WARNING_AT, \'YYYY-MM-DD HH24:MI:SS\')'
            : 'CAST(NULL AS VARCHAR2(19))';
        $review_status_column = $columns['review_status']
            ? 'REVIEW_STATUS'
            : '\'NOT_APPLICABLE\'';
        $reviewed_by_column = $columns['reviewed_by']
            ? 'REVIEWED_BY'
            : 'CAST(NULL AS NUMBER(19,0))';
        $reviewed_at_column = $columns['reviewed_at']
            ? 'TO_CHAR(REVIEWED_AT, \'YYYY-MM-DD HH24:MI:SS\')'
            : 'CAST(NULL AS VARCHAR2(19))';
        $review_note_column = $columns['review_note']
            ? 'REVIEW_NOTE'
            : 'CAST(NULL AS VARCHAR2(1000))';
        $sessions = $this->fetch_all(
            'SELECT s.SESSION_ID AS "session_id", s.KANDIDAT_ID AS "candidate_id",
                    ' . $application_id_column . ' AS "application_id", s.IDENTITY_STATUS AS "identity_status",
                    TO_CHAR(s.CREATED_AT, \'YYYY-MM-DD HH24:MI:SS\') AS "created_at",
                    TO_CHAR(s.COMPLETED_AT, \'YYYY-MM-DD HH24:MI:SS\') AS "completed_at",
                    TO_CHAR(s.RETENTION_UNTIL, \'YYYY-MM-DD HH24:MI:SS\') AS "retention_until",
                    NVL(p.NAMA_LENGKAP, p.NAMA_KANDIDAT) AS "candidate_name", p.EMAIL AS "candidate_email",
                    d.JUDUL_PEKERJAAN AS "position",
                    NVL(d.NAMA_DEPARTEMENT, k.NAMA_DEPARTEMEN) AS "department",
                    k.NAMA_DEALER AS "location"
             FROM HRS_PSY_PROCTOR_SESSIONS s
             JOIN HRS_PROFIL_KANDIDAT p ON p.KANDIDAT_ID = s.KANDIDAT_ID
             LEFT JOIN HRS_LAMARAN l ON l.LAMARAN_ID = ' . $application_id_column . '
             LEFT JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.DETAIL_LOWONGAN_ID = l.DETAIL_LOWONGAN_ID
             LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.KOLOM_PENDAFTARAN_ID = d.KOLOM_PENDAFTARAN_ID
             WHERE s.SESSION_ID = :session_id AND s.KANDIDAT_ID = :candidate_id
               AND s.RETENTION_UNTIL > CURRENT_TIMESTAMP',
            [ 'session_id' => $session_id, 'candidate_id' => $candidate_id ]
        );
        if ( $this->has_error() || ! isset( $sessions[0] ) ) {
            return null;
        }
        $events = $this->fetch_all(
            'SELECT EVENT_ID AS "event_id", SESSION_ID AS "session_id", EVENT_TYPE AS "event_type",
                    ' . $assessment_stage_column . ' AS "assessment_stage", FILE_KEY AS "file_key",
                    ' . $duration_column . ' AS "detection_duration_ms",
                    ' . $confidence_column . ' AS "detection_confidence",
                    ' . $severity_column . ' AS "severity",
                    ' . $repeat_count_column . ' AS "repeat_count",
                    ' . $warning_level_column . ' AS "warning_level",
                    ' . $warning_at_column . ' AS "warning_at",
                    ' . $review_status_column . ' AS "review_status",
                    ' . $reviewed_by_column . ' AS "reviewed_by",
                    ' . $reviewed_at_column . ' AS "reviewed_at",
                    ' . $review_note_column . ' AS "review_note",
                    ' . $client_ip_column . ' AS "client_ip", ' . $client_user_agent_column . ' AS "client_user_agent",
                    ACTOR_USER_ID AS "actor_user_id", TARGET_EVENT_ID AS "target_event_id",
                    TO_CHAR(EVENT_AT, \'YYYY-MM-DD HH24:MI:SS\') AS "event_at"
             FROM HRS_PSY_PROCTOR_EVENTS
             WHERE SESSION_ID = :session_id
             ORDER BY EVENT_AT, EVENT_ID',
            [ 'session_id' => $session_id ]
        );
        if ( $this->has_error() ) {
            return null;
        }
        return [ 'session' => $sessions[0], 'events' => $events ];
    }

    public function log_proctoring_report_download( int $candidate_id, string $session_id, int $admin_user_id ): bool {
        if ( $candidate_id < 1 || $admin_user_id < 1 || ! preg_match( '/\A[a-f0-9]{64}\z/', $session_id ) ) {
            return false;
        }
        $this->last_error = null;
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $lock = $connection->prepare(
                'SELECT SESSION_ID FROM HRS_PSY_PROCTOR_SESSIONS
                 WHERE SESSION_ID = :session_id AND KANDIDAT_ID = :candidate_id
                   AND RETENTION_UNTIL > CURRENT_TIMESTAMP FOR UPDATE'
            );
            $lock->execute( [ 'session_id' => $session_id, 'candidate_id' => $candidate_id ] );
            if ( false === $lock->fetchColumn() ) {
                $connection->rollBack();
                return false;
            }
            $event = $connection->prepare(
                'INSERT INTO HRS_PSY_PROCTOR_EVENTS (SESSION_ID, EVENT_TYPE, ASSESSMENT_STAGE, EVENT_AT, ACTOR_USER_ID)
                 VALUES (:session_id, \'REPORT_DOWNLOAD\', \'report\', CURRENT_TIMESTAMP, :admin_user_id)'
            );
            $event->execute( [ 'session_id' => $session_id, 'admin_user_id' => $admin_user_id ] );
            $connection->commit();
            return 1 === $event->rowCount();
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Psychotest report access audit failed', $exception );
            return false;
        }
    }

    /** @return array<string, mixed>|null */
    public function get_proctoring_image_record( int $candidate_id, string $session_id, int $event_id ): ?array {
        if ( $candidate_id < 1 || $event_id < 1 || ! preg_match( '/\A[a-f0-9]{64}\z/', $session_id ) ) {
            return null;
        }
        $this->last_error = null;
        $rows = $this->fetch_all(
            'SELECT e.EVENT_ID AS "event_id", e.SESSION_ID AS "session_id", e.FILE_KEY AS "file_key"
             FROM HRS_PSY_PROCTOR_EVENTS e
             JOIN HRS_PSY_PROCTOR_SESSIONS s ON s.SESSION_ID = e.SESSION_ID
             WHERE e.EVENT_ID = :event_id AND e.SESSION_ID = :session_id
               AND s.KANDIDAT_ID = :candidate_id AND e.FILE_KEY IS NOT NULL
               AND s.RETENTION_UNTIL > CURRENT_TIMESTAMP',
            [ 'event_id' => $event_id, 'session_id' => $session_id, 'candidate_id' => $candidate_id ]
        );
        return $rows[0] ?? null;
    }

    public function log_proctoring_image_access( string $session_id, int $admin_user_id, int $target_event_id ): bool {
        if ( ! preg_match( '/\A[a-f0-9]{64}\z/', $session_id ) || $admin_user_id < 1 || $target_event_id < 1 ) {
            return false;
        }
        $this->last_error = null;
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $lock = $connection->prepare(
                'SELECT SESSION_ID FROM HRS_PSY_PROCTOR_SESSIONS
                 WHERE SESSION_ID = :session_id AND RETENTION_UNTIL > CURRENT_TIMESTAMP FOR UPDATE'
            );
            $lock->execute( [ 'session_id' => $session_id ] );
            if ( false === $lock->fetchColumn() ) {
                $connection->rollBack();
                return false;
            }
            $target = $connection->prepare(
                'SELECT EVENT_ID FROM HRS_PSY_PROCTOR_EVENTS
                 WHERE EVENT_ID = :target_event_id AND SESSION_ID = :target_session_id AND FILE_KEY IS NOT NULL'
            );
            $target->execute( [ 'target_event_id' => $target_event_id, 'target_session_id' => $session_id ] );
            if ( false === $target->fetchColumn() ) {
                $connection->rollBack();
                return false;
            }
            $statement = $connection->prepare(
                'INSERT INTO HRS_PSY_PROCTOR_EVENTS (SESSION_ID, EVENT_TYPE, EVENT_AT, ACTOR_USER_ID, TARGET_EVENT_ID)
                 VALUES (:session_id, \'IMAGE_ACCESS\', CURRENT_TIMESTAMP, :admin_user_id, :target_event_id)'
            );
            $statement->execute(
                [ 'session_id' => $session_id, 'admin_user_id' => $admin_user_id, 'target_event_id' => $target_event_id ]
            );
            $connection->commit();
            return 1 === $statement->rowCount();
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Psychotest evidence access audit failed', $exception );
            return false;
        }
    }

    public function review_proctoring_identity( int $candidate_id, string $session_id, int $admin_user_id ): bool {
        if ( $candidate_id < 1 || $admin_user_id < 1 || ! preg_match( '/\A[a-f0-9]{64}\z/', $session_id ) ) {
            return false;
        }
        $this->last_error = null;
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $lock = $connection->prepare(
                'SELECT IDENTITY_STATUS FROM HRS_PSY_PROCTOR_SESSIONS
                 WHERE SESSION_ID = :session_id AND KANDIDAT_ID = :candidate_id
                   AND RETENTION_UNTIL > CURRENT_TIMESTAMP FOR UPDATE'
            );
            $lock->execute( [ 'session_id' => $session_id, 'candidate_id' => $candidate_id ] );
            if ( 'MANUAL_REVIEW' !== (string) $lock->fetchColumn() ) {
                throw new RuntimeException( 'Proctoring identity is not awaiting manual review.' );
            }
            $update = $connection->prepare(
                'UPDATE HRS_PSY_PROCTOR_SESSIONS SET IDENTITY_STATUS = \'MANUAL_VERIFIED\', UPDATED_AT = CURRENT_TIMESTAMP
                 WHERE SESSION_ID = :session_id AND KANDIDAT_ID = :candidate_id'
            );
            $update->execute( [ 'session_id' => $session_id, 'candidate_id' => $candidate_id ] );
            if ( 1 !== $update->rowCount() ) {
                throw new RuntimeException( 'Manual identity status could not be updated.' );
            }
            $event = $connection->prepare(
                'INSERT INTO HRS_PSY_PROCTOR_EVENTS (SESSION_ID, EVENT_TYPE, EVENT_AT, ACTOR_USER_ID)
                 VALUES (:session_id, \'MANUAL_VERIFIED\', CURRENT_TIMESTAMP, :admin_user_id)'
            );
            $event->execute( [ 'session_id' => $session_id, 'admin_user_id' => $admin_user_id ] );
            $connection->commit();
            return true;
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Psychotest manual identity review failed', $exception );
            return false;
        }
    }

    /** @return array<int, array{session_id: string, file_keys: array<int, string>}> */
    public function get_expired_proctoring_sessions(): array {
        $this->last_error = null;
        $sessions = $this->fetch_all(
            'SELECT SESSION_ID AS "session_id" FROM HRS_PSY_PROCTOR_SESSIONS WHERE RETENTION_UNTIL <= CURRENT_TIMESTAMP'
        );
        $expired = [];
        foreach ( $sessions as $session ) {
            $session_id = (string) ( $session['session_id'] ?? '' );
            if ( ! preg_match( '/\A[a-f0-9]{64}\z/', $session_id ) ) {
                continue;
            }
            $events = $this->fetch_all(
                'SELECT FILE_KEY AS "file_key" FROM HRS_PSY_PROCTOR_EVENTS
                 WHERE SESSION_ID = :session_id AND FILE_KEY IS NOT NULL',
                [ 'session_id' => $session_id ]
            );
            $expired[] = [
                'session_id' => $session_id,
                'file_keys' => array_values( array_map( 'strval', array_column( $events, 'file_key' ) ) ),
            ];
        }
        return $expired;
    }

    public function delete_expired_proctoring_session( string $session_id ): bool {
        if ( ! preg_match( '/\A[a-f0-9]{64}\z/', $session_id ) ) {
            return false;
        }
        $this->last_error = null;
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $check = $connection->prepare(
                'SELECT SESSION_ID FROM HRS_PSY_PROCTOR_SESSIONS
                 WHERE SESSION_ID = :session_id AND RETENTION_UNTIL <= CURRENT_TIMESTAMP FOR UPDATE'
            );
            $check->execute( [ 'session_id' => $session_id ] );
            if ( false === $check->fetchColumn() ) {
                $connection->rollBack();
                return false;
            }
            $events = $connection->prepare( 'DELETE FROM HRS_PSY_PROCTOR_EVENTS WHERE SESSION_ID = :session_id' );
            $events->execute( [ 'session_id' => $session_id ] );
            $session = $connection->prepare( 'DELETE FROM HRS_PSY_PROCTOR_SESSIONS WHERE SESSION_ID = :session_id' );
            $session->execute( [ 'session_id' => $session_id ] );
            $connection->commit();
            return true;
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Psychotest proctoring retention cleanup failed', $exception );
            return false;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_psychotest_results(): array {
        $rows = $this->fetch_all(
            'SELECT * FROM (' .
                'SELECT "candidate_id", "candidate_name", "candidate_email", "application_id", "test_id", "test_title", "result_id", "status", "started_at", "completed_at", "score", "response_count", "question_count" FROM (' .
                'SELECT p.KANDIDAT_ID AS "candidate_id", NVL(p.NAMA_LENGKAP, p.NAMA_KANDIDAT) AS "candidate_name", p.EMAIL AS "candidate_email", h.LAMARAN_ID AS "application_id", t.TES_PSIKOLOGI_ID AS "test_id", t.JUDUL AS "test_title", h.HASIL_TES_PSIKOLOGI AS "result_id", \'complete\' AS "status", TO_CHAR(h.MULAI_PADA, \'YYYY-MM-DD HH24:MI:SS\') AS "started_at", TO_CHAR(h.DIKUMPULKAN_PADA, \'YYYY-MM-DD HH24:MI:SS\') AS "completed_at", h.NILAI AS "score", COUNT(r.RESPON_PSIKOTES_ID) AS "response_count", (SELECT COUNT(*) FROM HRS_PERTANYAAN_PSIKOTES q WHERE q.TES_PSIKOLOGI_ID = t.TES_PSIKOLOGI_ID) AS "question_count" FROM HRS_HASIL_TES_PSIKOLOGI h JOIN HRS_TES_PSIKOLOGI t ON t.TES_PSIKOLOGI_ID = h.TES_PSIKOLOGI_ID JOIN HRS_PROFIL_KANDIDAT p ON p.KANDIDAT_ID = h.KANDIDAT_ID LEFT JOIN HRS_RESPON_PSIKOTES r ON r.HASIL_TES_PSIKOLOGI_ID = h.HASIL_TES_PSIKOLOGI AND r.KANDIDAT_ID = h.KANDIDAT_ID GROUP BY p.KANDIDAT_ID, p.NAMA_LENGKAP, p.NAMA_KANDIDAT, p.EMAIL, h.LAMARAN_ID, t.TES_PSIKOLOGI_ID, t.JUDUL, h.HASIL_TES_PSIKOLOGI, h.MULAI_PADA, h.DIKUMPULKAN_PADA, h.NILAI ' .
                'UNION ALL ' .
                'SELECT p.KANDIDAT_ID AS "candidate_id", NVL(p.NAMA_LENGKAP, p.NAMA_KANDIDAT) AS "candidate_name", p.EMAIL AS "candidate_email", CAST(NULL AS NUMBER) AS "application_id", t.TES_PSIKOLOGI_ID AS "test_id", t.JUDUL AS "test_title", CAST(NULL AS NUMBER) AS "result_id", \'active\' AS "status", TO_CHAR(MIN(r.DIBUAT_PADA), \'YYYY-MM-DD HH24:MI:SS\') AS "started_at", CAST(NULL AS VARCHAR2(19)) AS "completed_at", SUM(r.NILAI_DIPEROLEH) AS "score", COUNT(r.RESPON_PSIKOTES_ID) AS "response_count", (SELECT COUNT(*) FROM HRS_PERTANYAAN_PSIKOTES q WHERE q.TES_PSIKOLOGI_ID = t.TES_PSIKOLOGI_ID) AS "question_count" FROM HRS_RESPON_PSIKOTES r JOIN HRS_PERTANYAAN_PSIKOTES q ON q.PEERTANYAAN_PSIKOTES_ID = r.PERTANYAAN_PSIKOTES_ID JOIN HRS_TES_PSIKOLOGI t ON t.TES_PSIKOLOGI_ID = q.TES_PSIKOLOGI_ID JOIN HRS_PROFIL_KANDIDAT p ON p.KANDIDAT_ID = r.KANDIDAT_ID WHERE r.HASIL_TES_PSIKOLOGI_ID IS NULL GROUP BY p.KANDIDAT_ID, p.NAMA_LENGKAP, p.NAMA_KANDIDAT, p.EMAIL, t.TES_PSIKOLOGI_ID, t.JUDUL' .
                ') ORDER BY "started_at" DESC' .
            ') WHERE ROWNUM <= 250'
        );

        if ( empty( $rows ) ) {
            return [];
        }

        $iq_question_count = 0;
        try {
            $iq_q_stmt = $this->fetch_all(
                'SELECT COUNT(*) AS "cnt" FROM HRS_PERTANYAAN_PSIKOTES q JOIN HRS_TES_PSIKOLOGI t ON t.TES_PSIKOLOGI_ID = q.TES_PSIKOLOGI_ID WHERE (UPPER(t.JUDUL) LIKE \'%IQ%\' OR t.TES_PSIKOLOGI_ID IN (3,4,5,6)) AND NVL(q.IS_ACTIVE, 1) = 1'
            );
            $iq_question_count = absint( $iq_q_stmt[0]['cnt'] ?? 0 );
        } catch ( Throwable $e ) {
            $iq_question_count = 4;
        }
        if ( $iq_question_count <= 0 ) {
            $iq_question_count = 4;
        }

        $grouped_rows = [];
        $iq_sessions  = [];

        foreach ( $rows as $row ) {
            $test_title = (string) ( $row['test_title'] ?? '' );
            $test_id    = absint( $row['test_id'] ?? 0 );
            $cid        = absint( $row['candidate_id'] ?? 0 );
            $application_id = absint( $row['application_id'] ?? 0 );
            $is_iq      = in_array( $test_id, [ 3, 4, 5, 6 ], true ) || false !== stripos( $test_title, 'IQ' );

            if ( ! $is_iq ) {
                $grouped_rows[] = $row;
                continue;
            }

            $started_ts   = ! empty( $row['started_at'] ) ? strtotime( (string) $row['started_at'] ) : 0;
            $completed_ts = ! empty( $row['completed_at'] ) ? strtotime( (string) $row['completed_at'] ) : 0;
            $status_key   = 'complete' === ( $row['status'] ?? 'complete' ) ? 'complete' : 'active';

            $matched_key = null;
            foreach ( $iq_sessions as $skey => $sess ) {
                if ( $sess['candidate_id'] === $cid
                    && $sess['application_id'] === $application_id
                    && $sess['status'] === $status_key ) {
                    $sess_start  = ! empty( $sess['started_at'] ) ? strtotime( (string) $sess['started_at'] ) : 0;
                    $sess_done   = ! empty( $sess['completed_at'] ) ? strtotime( (string) $sess['completed_at'] ) : 0;
                    $close_start = ( $started_ts > 0 && $sess_start > 0 && abs( $started_ts - $sess_start ) <= 86400 );
                    $close_done  = ( $completed_ts > 0 && $sess_done > 0 && abs( $completed_ts - $sess_done ) <= 86400 );
                    if ( $close_start || $close_done ) {
                        $matched_key = $skey;
                        break;
                    }
                }
            }

            if ( null === $matched_key ) {
                $matched_key = "iq_{$cid}_{$status_key}_" . uniqid( '', true );
                $iq_sessions[ $matched_key ] = [
                    'candidate_id'       => $cid,
                    'application_id'     => $application_id,
                    'candidate_name'     => (string) ( $row['candidate_name'] ?? '' ),
                    'candidate_email'    => (string) ( $row['candidate_email'] ?? '' ),
                    'test_id'            => 3,
                    'test_title'         => 'Tes Kemampuan Kognitif (IQ)',
                    'result_id'          => $row['result_id'] ?? null,
                    'status'             => $status_key,
                    'started_at'         => (string) ( $row['started_at'] ?? '' ),
                    'completed_at'       => (string) ( $row['completed_at'] ?? '' ),
                    'score'              => (float) ( $row['score'] ?? 0 ),
                    'response_count'     => absint( $row['response_count'] ?? 0 ),
                    'question_count'     => $iq_question_count,
                    'completed_subtests' => [ $test_id ],
                ];
            } else {
                $sess = &$iq_sessions[ $matched_key ];
                $sess['response_count'] += absint( $row['response_count'] ?? 0 );
                $sess['completed_subtests'][] = $test_id;
                if ( ! empty( $row['started_at'] ) && ( empty( $sess['started_at'] ) || strtotime( (string) $row['started_at'] ) < strtotime( (string) $sess['started_at'] ) ) ) {
                    $sess['started_at'] = (string) $row['started_at'];
                }
                if ( ! empty( $row['completed_at'] ) && ( empty( $sess['completed_at'] ) || strtotime( (string) $row['completed_at'] ) > strtotime( (string) $sess['completed_at'] ) ) ) {
                    $sess['completed_at'] = (string) $row['completed_at'];
                }
                unset( $sess );
            }
        }

        $candidate_breakdowns = [];
        foreach ( $iq_sessions as &$sess ) {
            $cid = absint( $sess['candidate_id'] ?? 0 );
            $application_id = absint( $sess['application_id'] ?? 0 );
            $breakdown_key = $cid . ':' . $application_id;
            if ( $application_id > 0 && ! isset( $candidate_breakdowns[ $breakdown_key ] ) ) {
                $candidate_breakdowns[ $breakdown_key ] = $this->get_candidate_psychotest_score_breakdown( $cid, $application_id );
            }
            $breakdown = $candidate_breakdowns[ $breakdown_key ] ?? [];
            if ( ! empty( $breakdown['score_iq'] ) ) {
                $sess['score'] = (int) $breakdown['score_iq'];
            } else {
                $sess['score'] = (int) round( 80 + ( min( 1, $sess['response_count'] / max( 1, $sess['question_count'] ) ) * 20 ) );
            }

            $subtest_unique = count( array_unique( $sess['completed_subtests'] ) );
            $sess['response_count'] = max( $sess['response_count'], min( $subtest_unique, $sess['question_count'] ) );
            $sess['response_count'] = min( $sess['response_count'], $sess['question_count'] );
            unset( $sess['completed_subtests'] );
            $grouped_rows[] = $sess;
        }
        unset( $sess );

        usort(
            $grouped_rows,
            static fn( array $a, array $b ): int => strcmp( (string) ( $b['started_at'] ?? '' ), (string) ( $a['started_at'] ?? '' ) )
        );

        $rows = $grouped_rows;

        $candidate_ids = array_values( array_unique( array_filter( array_map( 'absint', array_column( $rows, 'candidate_id' ) ) ) ) );
        $apps_by_candidate = [];
        foreach ( $candidate_ids as $cid ) {
            $cand_apps = $this->get_applicant_applications( (string) $cid );
            if ( ! empty( $cand_apps ) ) {
                foreach ( $cand_apps as $candidate_app ) {
                    $app_id = absint( $candidate_app['id'] ?? 0 );
                    if ( $app_id > 0 ) {
                        $apps_by_candidate[ $cid . ':' . $app_id ] = $candidate_app;
                    }
                }
            }
        }

        foreach ( $rows as &$row ) {
            $cid = absint( $row['candidate_id'] ?? 0 );
            $application_id = absint( $row['application_id'] ?? 0 );
            $app = $application_id > 0 ? ( $apps_by_candidate[ $cid . ':' . $application_id ] ?? null ) : null;
            $row['position'] = (string) ( $app['title'] ?? '' );
            $row['location'] = (string) ( $app['location'] ?? '' );
            $row['application_code'] = (string) ( $app['token'] ?? '' );
        }
        unset( $row );

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_accepted_applications_by_vacancy(): array {
        $this->last_error = null;
        try {
            $rows = $this->fetch_all(
                'SELECT l.LAMARAN_ID AS "application_id",
                        l.DETAIL_LOWONGAN_ID AS "vacancy_id",
                        NVL(d.JUDUL_PEKERJAAN, k.JUDUL_PEKERJAAN) AS "title",
                        TO_CHAR(NVL(l.CREATED_AT, l.TANGGAL_MELAMAR), \'YYYY-MM-DD\') AS "application_created_at",
                        TO_CHAR(NVL(l.UPDATED_AT, l.CREATED_AT), \'YYYY-MM-DD\') AS "updated_at",
                        (SELECT TO_CHAR(MAX(r.TANGGAL_STATUS), \'YYYY-MM-DD\') 
                         FROM HRS_RIWAYAT_STATUS_PELAMAR r 
                         WHERE r.LAMARAN_ID = l.LAMARAN_ID 
                           AND UPPER(TRIM(r.STATUS_SELEKSI)) IN (\'DITERIMA\', \'ACCEPTED\', \'LOLOS\')) AS "decision_date",
                        (SELECT TO_CHAR(MAX(rk.TANGGAL_WAWANCARA), \'YYYY-MM-DD\') 
                         FROM HRS_REKAPAN_KEPUTUSAN_HR rk 
                         WHERE rk.KANDIDAT_ID = p.KANDIDAT_ID 
                           AND UPPER(TRIM(rk.KEPUTUSAN_AKHIR)) IN (\'DITERIMA\', \'ACCEPTED\', \'LOLOS\')) AS "hr_decision_date"
                 FROM HRS_LAMARAN l
                 LEFT JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.DETAIL_LOWONGAN_ID = l.DETAIL_LOWONGAN_ID
                 LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.KOLOM_PENDAFTARAN_ID = d.KOLOM_PENDAFTARAN_ID OR k.KOLOM_PENDAFTARAN_ID = l.DETAIL_LOWONGAN_ID
                 LEFT JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.PROFILE_KANDIDAT_LOGIN = l.PROFILE_KANDIDAT_ID
                 LEFT JOIN HRS_PROFIL_KANDIDAT p ON p.KANDIDAT_ID = pkl.KANDIDAT_ID
                 WHERE UPPER(TRIM(NVL(l.STATUS_AKHIR, l.STATUS_TERKINI))) IN (\'DITERIMA\', \'ACCEPTED\', \'LOLOS\')
                 ORDER BY NVL(l.UPDATED_AT, l.CREATED_AT) ASC, l.LAMARAN_ID ASC'
            );
            return $rows;
        } catch ( Throwable $e ) {
            return [];
        }
    }

    /**
     * Load completed psychotest results by exact candidate and saved result IDs.
     *
     * @param array<int, int> $result_ids
     * @return array<int, array<string, mixed>>
     */
    public function get_psychotest_results_for_report( int $candidate_id, int $application_id, array $result_ids ): array {
        $result_ids = array_values(
            array_unique(
                array_filter(
                    array_map( 'absint', $result_ids ),
                    static fn( int $result_id ): bool => $result_id > 0
                )
            )
        );
        if ( $candidate_id < 1 || $application_id < 1 || empty( $result_ids ) ) {
            return [];
        }

        $parameters = [ 'candidate_id' => $candidate_id, 'application_id' => $application_id ];
        $placeholders = [];
        foreach ( $result_ids as $index => $result_id ) {
            $placeholder = 'result_id_' . $index;
            $placeholders[] = ':' . $placeholder;
            $parameters[ $placeholder ] = $result_id;
        }

        return $this->fetch_all(
            'SELECT p.KANDIDAT_ID AS "candidate_id",
                    NVL(p.NAMA_LENGKAP, p.NAMA_KANDIDAT) AS "candidate_name",
                    p.EMAIL AS "candidate_email",
                    t.TES_PSIKOLOGI_ID AS "test_id",
                    t.JUDUL AS "test_title",
                    h.HASIL_TES_PSIKOLOGI AS "result_id",
                    \'complete\' AS "status",
                    TO_CHAR(h.MULAI_PADA, \'YYYY-MM-DD HH24:MI:SS\') AS "started_at",
                    TO_CHAR(h.DIKUMPULKAN_PADA, \'YYYY-MM-DD HH24:MI:SS\') AS "completed_at",
                    h.NILAI AS "score",
                    COUNT(r.RESPON_PSIKOTES_ID) AS "response_count",
                    (SELECT COUNT(*) FROM HRS_PERTANYAAN_PSIKOTES q
                     WHERE q.TES_PSIKOLOGI_ID = t.TES_PSIKOLOGI_ID) AS "question_count"
             FROM HRS_HASIL_TES_PSIKOLOGI h
             JOIN HRS_TES_PSIKOLOGI t ON t.TES_PSIKOLOGI_ID = h.TES_PSIKOLOGI_ID
             JOIN HRS_PROFIL_KANDIDAT p ON p.KANDIDAT_ID = h.KANDIDAT_ID
             LEFT JOIN HRS_RESPON_PSIKOTES r
               ON r.HASIL_TES_PSIKOLOGI_ID = h.HASIL_TES_PSIKOLOGI
              AND r.KANDIDAT_ID = h.KANDIDAT_ID
             WHERE p.KANDIDAT_ID = :candidate_id
               AND h.LAMARAN_ID = :application_id
               AND h.HASIL_TES_PSIKOLOGI IN (' . implode( ', ', $placeholders ) . ')
             GROUP BY p.KANDIDAT_ID, p.NAMA_LENGKAP, p.NAMA_KANDIDAT, p.EMAIL,
                      t.TES_PSIKOLOGI_ID, t.JUDUL, h.HASIL_TES_PSIKOLOGI,
                      h.MULAI_PADA, h.DIKUMPULKAN_PADA, h.NILAI
             ORDER BY h.MULAI_PADA, h.HASIL_TES_PSIKOLOGI',
            $parameters
        );
    }

    /**
     * @param array<int, int> $selected_answer_ids
     * @return array{success: bool, response_id?: int, error?: string}
     */
    public function save_iq_response( int $candidate_id, int $question_id, array $selected_answer_ids, int $response_id = 0 ): array {
        $selected_answer_ids = array_values( array_unique( array_filter( array_map( 'absint', $selected_answer_ids ) ) ) );
        if ( $candidate_id < 1 || $question_id < 1 ) {
            return [ 'success' => false, 'error' => 'Jawaban tes IQ tidak valid.' ];
        }

        $question_types = $this->fetch_all(
            'SELECT JENIS_PERTANYAAN AS "type" FROM HRS_PERTANYAAN_PSIKOTES WHERE PEERTANYAAN_PSIKOTES_ID = :question_id',
            [ 'question_id' => $question_id ]
        );
        if ( $this->has_error() ) {
            return [ 'success' => false, 'error' => 'Tipe soal tes IQ tidak dapat dibaca dari Oracle.' ];
        }
        if ( ! isset( $question_types[0]['type'] ) ) {
            return [ 'success' => false, 'error' => 'Soal tes IQ tidak ditemukan.' ];
        }
        $maximum_answers = $this->psychotest_allows_multiple_answers( (string) $question_types[0]['type'] ) ? 2 : 1;
        if ( $maximum_answers < count( $selected_answer_ids ) ) {
            return [ 'success' => false, 'error' => 'Jumlah pilihan melebihi batas untuk soal ini.' ];
        }

        $choices = $this->fetch_all(
            'SELECT JAWABAN_PSIKOTES_ID AS "id", APAKAH_BENAR AS "is_correct", NILAI AS "score" FROM HRS_JAWABAN_PSIKOTES WHERE PERTANYAAN_PSIKOTES_ID = :question_id',
            [ 'question_id' => $question_id ]
        );
        $choices_by_id = [];
        foreach ( $choices as $choice ) {
            $choices_by_id[(int) $choice['id']] = $choice;
        }
        foreach ( $selected_answer_ids as $answer_id ) {
            if ( ! isset( $choices_by_id[ $answer_id ] ) ) {
                return [ 'success' => false, 'error' => 'Pilihan jawaban tidak sesuai dengan soal IQ.' ];
            }
        }

        $score = 0.0;
        foreach ( $selected_answer_ids as $answer_id ) {
            if ( 1 === (int) $choices_by_id[ $answer_id ]['is_correct'] ) {
                $score += (float) $choices_by_id[ $answer_id ]['score'];
            }
        }
        $answer_json = wp_json_encode( $selected_answer_ids );
        if ( ! is_string( $answer_json ) ) {
            return [ 'success' => false, 'error' => 'Jawaban tes IQ tidak dapat diproses.' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $saved = $this->save_psychotest_response(
                $connection,
                $candidate_id,
                $question_id,
                $response_id,
                $answer_json,
                $score
            );
            $delete = $connection->prepare( 'DELETE FROM HRS_PILIHAN_RESPON_PSIKOTES WHERE RESPON_PSIKOTES_ID = :response_id' );
            $delete->execute( [ 'response_id' => $saved['response_id'] ] );
            if ( $selected_answer_ids ) {
                $insert = $connection->prepare(
                    'INSERT INTO HRS_PILIHAN_RESPON_PSIKOTES (RESPON_PSIKOTES_ID, JAWABAN_PSIKOTES_ID) VALUES (:response_id, :answer_id)'
                );
                foreach ( $selected_answer_ids as $answer_id ) {
                    $insert->execute( [ 'response_id' => $saved['response_id'], 'answer_id' => $answer_id ] );
                }
            }
            $connection->commit();
            return [ 'success' => true, 'response_id' => $saved['response_id'] ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => 'Respons tes IQ tidak dapat diperbarui.' ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'IQ response save failed', $exception );
            return [ 'success' => false, 'error' => 'Jawaban tes IQ gagal disimpan ke Oracle.' ];
        }
    }

    /**
     * Remove an unanswered IQ draft response that has not been attached to a result.
     *
     * @return array{success: bool, error?: string}
     */
    public function delete_iq_response( int $candidate_id, int $question_id, int $response_id ): array {
        if ( $candidate_id < 1 || $question_id < 1 || $response_id < 1 ) {
            return [ 'success' => false, 'error' => 'Respons kosong tes IQ tidak valid.' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $delete_choices = $connection->prepare(
                'DELETE FROM HRS_PILIHAN_RESPON_PSIKOTES
                 WHERE RESPON_PSIKOTES_ID = :response_id
                   AND EXISTS (
                       SELECT 1 FROM HRS_RESPON_PSIKOTES r
                       WHERE r.RESPON_PSIKOTES_ID = :response_id_check
                         AND r.KANDIDAT_ID = :candidate_id
                         AND r.PERTANYAAN_PSIKOTES_ID = :question_id
                         AND r.HASIL_TES_PSIKOLOGI_ID IS NULL
                   )'
            );
            $delete_choices->execute(
                [
                    'response_id' => $response_id,
                    'response_id_check' => $response_id,
                    'candidate_id' => $candidate_id,
                    'question_id' => $question_id,
                ]
            );
            $delete_response = $connection->prepare(
                'DELETE FROM HRS_RESPON_PSIKOTES
                 WHERE RESPON_PSIKOTES_ID = :response_id
                   AND KANDIDAT_ID = :candidate_id
                   AND PERTANYAAN_PSIKOTES_ID = :question_id
                   AND HASIL_TES_PSIKOLOGI_ID IS NULL'
            );
            $delete_response->execute(
                [
                    'response_id' => $response_id,
                    'candidate_id' => $candidate_id,
                    'question_id' => $question_id,
                ]
            );
            if ( 1 !== $delete_response->rowCount() ) {
                throw new InvalidArgumentException( 'Unanswered response is not editable.' );
            }
            $connection->commit();
            return [ 'success' => true ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => 'Respons kosong tes IQ tidak dapat dihapus.' ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'IQ empty response delete failed', $exception );
            return [ 'success' => false, 'error' => 'Jawaban kosong tes IQ gagal dibersihkan dari Oracle.' ];
        }
    }

    /**
     * @param array<int, int> $response_ids
     * @return array{success: bool, result_id?: int, error?: string}
     */
    public function complete_iq_subtest( int $candidate_id, int $application_id, int $test_id, string $started_at, array $response_ids ): array {
        return $this->complete_psychotest_result( $candidate_id, $application_id, $test_id, $started_at, $response_ids );
    }

    /**
     * Remove only one applicant's Pauli attempt for one application.
     *
     * @param array<int, int> $response_ids
     * @return array{success: bool, result_count?: int, response_count?: int, error?: string}
     */
    public function reset_pauli_assessment( int $candidate_id, int $application_id, int $test_id, array $response_ids ): array {
        if ( $candidate_id < 1 || $application_id < 1 || $test_id < 1 ) {
            return [ 'success' => false, 'error' => 'Data reset Pauli tidak valid.' ];
        }

        $pauli_tests = $this->get_pauli_assessment( true );
        $pauli_test_ids = array_map( static fn ( array $test ): int => absint( $test['ID'] ?? 0 ), $pauli_tests );
        if ( $this->has_error() || ! in_array( $test_id, $pauli_test_ids, true ) ) {
            return [ 'success' => false, 'error' => 'Tes Pauli tidak dapat diverifikasi.' ];
        }

        $response_ids = array_values( array_unique( array_filter( array_map( 'absint', $response_ids ) ) ) );
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();

            $application_check = $connection->prepare(
                'SELECT l.LAMARAN_ID
                 FROM HRS_LAMARAN l
                 JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.PROFILE_KANDIDAT_LOGIN = l.PROFILE_KANDIDAT_ID
                 WHERE l.LAMARAN_ID = :application_id AND pkl.KANDIDAT_ID = :candidate_id'
            );
            $application_check->execute( [ 'application_id' => $application_id, 'candidate_id' => $candidate_id ] );
            if ( false === $application_check->fetchColumn() ) {
                throw new InvalidArgumentException( 'Assessment application does not match this candidate.' );
            }

            $result_statement = $connection->prepare(
                'SELECT HASIL_TES_PSIKOLOGI
                 FROM HRS_HASIL_TES_PSIKOLOGI
                 WHERE KANDIDAT_ID = :candidate_id
                   AND LAMARAN_ID = :application_id
                   AND TES_PSIKOLOGI_ID = :test_id
                 FOR UPDATE'
            );
            $result_statement->execute(
                [
                    'candidate_id' => $candidate_id,
                    'application_id' => $application_id,
                    'test_id' => $test_id,
                ]
            );
            $result_ids = array_values( array_unique( array_filter( array_map( 'absint', $result_statement->fetchAll( PDO::FETCH_COLUMN ) ) ) ) );

            $response_ids_to_delete = [];
            $linked_response_statement = $connection->prepare(
                $this->normalize_psychotest_question_id_sql( 'SELECT r.RESPON_PSIKOTES_ID
                 FROM HRS_RESPON_PSIKOTES r
                 JOIN HRS_PERTANYAAN_PSIKOTES q ON q.PEERTANYAAN_PSIKOTES_ID = r.PERTANYAAN_PSIKOTES_ID
                 WHERE r.KANDIDAT_ID = :candidate_id
                   AND r.HASIL_TES_PSIKOLOGI_ID = :result_id
                   AND q.TES_PSIKOLOGI_ID = :test_id' )
            );
            foreach ( $result_ids as $result_id ) {
                $linked_response_statement->execute(
                    [
                        'candidate_id' => $candidate_id,
                        'result_id' => $result_id,
                        'test_id' => $test_id,
                    ]
                );
                $response_ids_to_delete = array_merge( $response_ids_to_delete, array_map( 'absint', $linked_response_statement->fetchAll( PDO::FETCH_COLUMN ) ) );
            }

            if ( $response_ids ) {
                $state_response_statement = $connection->prepare(
                    $this->normalize_psychotest_question_id_sql( 'SELECT r.RESPON_PSIKOTES_ID
                     FROM HRS_RESPON_PSIKOTES r
                     JOIN HRS_PERTANYAAN_PSIKOTES q ON q.PEERTANYAAN_PSIKOTES_ID = r.PERTANYAAN_PSIKOTES_ID
                     WHERE r.KANDIDAT_ID = :candidate_id
                       AND r.RESPON_PSIKOTES_ID = :response_id
                       AND q.TES_PSIKOLOGI_ID = :test_id' )
                );
                foreach ( $response_ids as $response_id ) {
                    $state_response_statement->execute(
                        [
                            'candidate_id' => $candidate_id,
                            'response_id' => $response_id,
                            'test_id' => $test_id,
                        ]
                    );
                    $saved_response_id = absint( $state_response_statement->fetchColumn() );
                    if ( $saved_response_id > 0 ) {
                        $response_ids_to_delete[] = $saved_response_id;
                    }
                }
            }
            $response_ids_to_delete = array_values( array_unique( array_filter( $response_ids_to_delete ) ) );

            $delete_choices = $connection->prepare( 'DELETE FROM HRS_PILIHAN_RESPON_PSIKOTES WHERE RESPON_PSIKOTES_ID = :response_id' );
            $delete_response = $connection->prepare(
                'DELETE FROM HRS_RESPON_PSIKOTES
                 WHERE RESPON_PSIKOTES_ID = :response_id AND KANDIDAT_ID = :candidate_id'
            );
            foreach ( $response_ids_to_delete as $response_id ) {
                $delete_choices->execute( [ 'response_id' => $response_id ] );
                $delete_response->execute( [ 'response_id' => $response_id, 'candidate_id' => $candidate_id ] );
                if ( 1 !== $delete_response->rowCount() ) {
                    throw new InvalidArgumentException( 'Pauli response could not be deleted.' );
                }
            }

            $delete_result = $connection->prepare(
                'DELETE FROM HRS_HASIL_TES_PSIKOLOGI
                 WHERE HASIL_TES_PSIKOLOGI = :result_id
                   AND KANDIDAT_ID = :candidate_id
                   AND LAMARAN_ID = :application_id
                   AND TES_PSIKOLOGI_ID = :test_id'
            );
            foreach ( $result_ids as $result_id ) {
                $delete_result->execute(
                    [
                        'result_id' => $result_id,
                        'candidate_id' => $candidate_id,
                        'application_id' => $application_id,
                        'test_id' => $test_id,
                    ]
                );
                if ( 1 !== $delete_result->rowCount() ) {
                    throw new InvalidArgumentException( 'Pauli result could not be deleted.' );
                }
            }

            $connection->commit();
            return [
                'success' => true,
                'result_count' => count( $result_ids ),
                'response_count' => count( $response_ids_to_delete ),
            ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => 'Data hasil Pauli tidak cocok dengan kandidat atau lamaran ini.' ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Pauli assessment reset failed', $exception );
            return [ 'success' => false, 'error' => 'Hasil Pauli gagal direset dari Oracle.' ];
        }
    }

    /**
     * @param array<int, int> $numbers
     * @return array{success: bool, response_id?: int, error?: string}
     */
    public function save_pauli_column_response( int $candidate_id, int $test_id, int $question_id, int $response_id, string $answers, array $numbers, int $answer_width = 1, int $period_seconds = 0 ): array {
        $numbers = array_values( array_map( 'absint', $numbers ) );
        $answer_count = count( $numbers ) - 1;
        if ( $candidate_id < 1 || $test_id < 1 || $question_id < 1
            || 1 > $answer_count || ! in_array( $answer_width, [ 1, 3 ], true )
            || ! in_array( $period_seconds, [ 0, 180 ], true )
            || self::matches_pauli_answers( $answers, $answer_width, $answer_count ) === false
            || count( array_filter( $numbers, static fn ( int $number ): bool => $number > ( 1 === $answer_width ? 9 : 99 ) ) ) > 0 ) {
            return [ 'success' => false, 'error' => 'Kolom tes Pauli tidak valid.' ];
        }
        if ( ! $this->question_belongs_to_test( $test_id, $question_id ) ) {
            return [ 'success' => false, 'error' => 'Kolom tidak termasuk dalam tes Pauli.' ];
        }

        if ( 1 === $answer_width ) {
            $answer_json = wp_json_encode(
                [ 'numbers' => $numbers, 'answers' => $answers ],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        } else {
            $packed_numbers = '';
            $packed_answers = '';
            for ( $index = 0; $index <= $answer_count; $index++ ) {
                $packed_numbers .= pack( 'C', $numbers[ $index ] );
                if ( $index < $answer_count ) {
                    $answer = substr( $answers, $index * $answer_width, $answer_width );
                    $packed_answers .= pack( 'C', '---' === $answer ? 255 : (int) $answer );
                }
            }
            $answer_json = wp_json_encode(
                [
                    'format' => 'pauli-v2',
                    'numbers' => base64_encode( $packed_numbers ),
                    'answers' => base64_encode( $packed_answers ),
                    'period_seconds' => $period_seconds,
                ],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        }
        if ( ! is_string( $answer_json ) ) {
            return [ 'success' => false, 'error' => 'Jawaban tes Pauli tidak dapat diproses.' ];
        }
        $score = 0;
        for ( $index = 0; $index < $answer_count; $index++ ) {
            $answer = substr( $answers, $index * $answer_width, $answer_width );
            $expected = $numbers[ $index ] + $numbers[ $index + 1 ];
            if ( 1 === $answer_width ) {
                $expected %= 10;
            }
            $answer_value = ctype_digit( $answer ) ? (int) $answer : -1;
            if ( $answer_value === $expected || ( 3 === $answer_width && $answer_value === $expected % 10 ) ) {
                $score++;
            }
        }
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $previous_answer_json = null;
            if ( $response_id > 0 ) {
                $previous_statement = $connection->prepare(
                    'SELECT TEKS_JAWABAN
                     FROM HRS_RESPON_PSIKOTES
                     WHERE RESPON_PSIKOTES_ID = :response_id
                       AND KANDIDAT_ID = :candidate_id
                       AND PERTANYAAN_PSIKOTES_ID = :question_id
                       AND HASIL_TES_PSIKOLOGI_ID IS NULL
                     FOR UPDATE'
                );
                $previous_statement->execute(
                    [
                        'response_id' => $response_id,
                        'candidate_id' => $candidate_id,
                        'question_id' => $question_id,
                    ]
                );
                $previous_answer = $previous_statement->fetchColumn();
                if ( false === $previous_answer ) {
                    // This response is no longer editable; save the active attempt as a new response.
                    $response_id = 0;
                } elseif ( null !== $previous_answer ) {
                    $previous_answer_json = $this->oracle_lob_to_string( $previous_answer );
                }
            }

            $answer_data = json_decode( $answer_json, true );
            if ( ! is_array( $answer_data ) ) {
                throw new RuntimeException( 'Unable to decode Pauli response.' );
            }
            $answer_data = array_merge(
                $answer_data,
                self::build_pauli_correction_metadata( $previous_answer_json, $answers, $numbers, $answer_width, $answer_count )
            );
            $answer_json = wp_json_encode( $answer_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
            if ( ! is_string( $answer_json ) ) {
                throw new RuntimeException( 'Unable to encode Pauli correction metadata.' );
            }

            try {
                $saved = $this->save_psychotest_response( $connection, $candidate_id, $question_id, $response_id, $answer_json, (float) $score, 65536 );
            } catch ( InvalidArgumentException $exception ) {
                if ( 0 === $response_id || 'Response is not editable.' !== $exception->getMessage() ) {
                    throw $exception;
                }
                $saved = $this->save_psychotest_response( $connection, $candidate_id, $question_id, 0, $answer_json, (float) $score, 65536 );
            }
            $connection->commit();
            return [ 'success' => true, 'response_id' => $saved['response_id'] ];
        } catch ( InvalidArgumentException $exception ) {
            if ( isset( $connection ) && $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => 'Respons kolom Pauli tidak dapat diperbarui.' ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( isset( $connection ) && $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Pauli response save failed', $exception );
            return [ 'success' => false, 'error' => 'Jawaban tes Pauli gagal disimpan ke Oracle.' ];
        }
    }

    /**
     * @param array<int, int> $numbers
     * @return array{total_answered: int, total_correct: int, total_wrong: int}
     */
    private static function calculate_legacy_pauli_response_metrics( string $answers, array $numbers, int $stored_score ): array {
        $numbers = array_values( array_map( 'intval', $numbers ) );
        $answer_count = max( 0, count( $numbers ) - 1 );
        $answer_width = $answer_count > 0 && 0 === strlen( $answers ) % $answer_count
            ? intdiv( strlen( $answers ), $answer_count )
            : 0;
        $total_answered = 0;
        $total_correct = $stored_score;
        $total_wrong = 0;

        if ( in_array( $answer_width, [ 1, 3 ], true ) ) {
            $recomputed_correct = 0;
            for ( $index = 0; $index < $answer_count; $index++ ) {
                $answer = substr( $answers, $index * $answer_width, $answer_width );
                if ( str_repeat( '-', $answer_width ) === $answer || ! ctype_digit( $answer ) ) {
                    continue;
                }

                $total_answered++;
                $expected = $numbers[ $index ] + $numbers[ $index + 1 ];
                $answer_value = (int) $answer;
                $correct = 1 === $answer_width
                    ? $answer_value === $expected % 10
                    : ( $answer_value === $expected || $answer_value === $expected % 10 );
                if ( $correct ) {
                    $recomputed_correct++;
                }
            }
            if ( $total_answered > 0 ) {
                $total_correct = $recomputed_correct;
            }
        } else {
            $total_answered = max( 0, (int) preg_match_all( '/[0-9]/', $answers ) );
        }

        $total_wrong = max( 0, $total_answered - $total_correct );
        return [
            'total_answered' => $total_answered,
            'total_correct' => $total_correct,
            'total_wrong' => $total_wrong,
        ];
    }

    /**
     * @param array<int, int> $numbers
     * @return array{correction_version: int, corrections_known: bool, correction_mask: string, correction_count: int}
     */
    private static function build_pauli_correction_metadata( ?string $previous_json, string $answers, array $numbers, int $answer_width, int $answer_count ): array {
        $mask = str_repeat( "\0", intdiv( $answer_count + 7, 8 ) );
        $previous_values = null;
        $previous_numbers = null;
        $previous_count = 0;

        if ( null !== $previous_json && '' !== $previous_json ) {
            $previous = json_decode( $previous_json, true );
            if (
                ! is_array( $previous )
                || 2 !== absint( $previous['correction_version'] ?? 0 )
                || true !== ( $previous['corrections_known'] ?? false )
            ) {
                return [ 'correction_version' => 2, 'corrections_known' => false, 'correction_mask' => '', 'correction_count' => 0 ];
            }

            $stored_mask = base64_decode( (string) ( $previous['correction_mask'] ?? '' ), true );
            $previous_numbers = self::decode_pauli_saved_numbers( $previous );
            $previous_count = null !== $previous_numbers ? max( 0, count( $previous_numbers ) - 1 ) : 0;
            $previous_values = self::decode_pauli_saved_answers( $previous, $answer_width, $previous_count );
            $expected_mask_length = intdiv( $previous_count + 7, 8 );
            if (
                false === $stored_mask
                || strlen( $stored_mask ) !== $expected_mask_length
                || null === $previous_values
                || null === $previous_numbers
            ) {
                return [ 'correction_version' => 2, 'corrections_known' => false, 'correction_mask' => '', 'correction_count' => 0 ];
            }
            $mask = str_pad( substr( $stored_mask, 0, strlen( $mask ) ), strlen( $mask ), "\0" );
        }

        if ( null !== $previous_values ) {
            for ( $index = 0; $index < min( $answer_count, $previous_count ); $index++ ) {
                $answer = substr( $answers, $index * $answer_width, $answer_width );
                $current_value = str_repeat( '-', $answer_width ) === $answer ? null : (int) $answer;
                if (
                    null !== $previous_values[ $index ]
                    && null !== $current_value
                    && ! self::is_pauli_answer_correct( $previous_values[ $index ], $previous_numbers, $index, $answer_width )
                    && self::is_pauli_answer_correct( $current_value, $numbers, $index, $answer_width )
                ) {
                    $byte_index = intdiv( $index, 8 );
                    $mask[ $byte_index ] = chr( ord( $mask[ $byte_index ] ) | ( 1 << ( $index % 8 ) ) );
                }
            }
        }

        $correction_count = 0;
        for ( $index = 0, $mask_length = strlen( $mask ); $index < $mask_length; $index++ ) {
            $byte = ord( $mask[ $index ] );
            while ( $byte > 0 ) {
                $correction_count += $byte & 1;
                $byte >>= 1;
            }
        }

        return [
            'correction_version' => 2,
            'corrections_known' => true,
            'correction_mask' => base64_encode( $mask ),
            'correction_count' => $correction_count,
        ];
    }

    /**
     * @param array<int, int> $numbers
     */
    private static function is_pauli_answer_correct( int $answer, array $numbers, int $index, int $answer_width ): bool {
        if ( ! isset( $numbers[ $index ], $numbers[ $index + 1 ] ) ) {
            return false;
        }
        $expected = $numbers[ $index ] + $numbers[ $index + 1 ];
        return $answer === ( 1 === $answer_width ? $expected % 10 : $expected )
            || ( 3 === $answer_width && $answer === $expected % 10 );
    }

    /**
     * @param array<string, mixed> $decoded
     * @return array<int, int>|null
     */
    private static function decode_pauli_saved_numbers( array $decoded ): ?array {
        if ( 'pauli-v2' === ( $decoded['format'] ?? '' ) ) {
            $numbers_raw = base64_decode( (string) ( $decoded['numbers'] ?? '' ), true );
            if ( false === $numbers_raw ) {
                return null;
            }
            return array_values( unpack( 'C*', $numbers_raw ) ?: [] );
        }
        if ( ! is_array( $decoded['numbers'] ?? null ) ) {
            return null;
        }
        return array_values( array_map( 'absint', $decoded['numbers'] ) );
    }

    /**
     * @return array<int, int|null>|null
     */
    private static function decode_pauli_saved_answers( array $decoded, int $answer_width, int $answer_count ): ?array {
        if ( 'pauli-v2' === ( $decoded['format'] ?? '' ) ) {
            $answers_raw = base64_decode( (string) ( $decoded['answers'] ?? '' ), true );
            if ( false === $answers_raw || $answer_count !== strlen( $answers_raw ) ) {
                return null;
            }
            $values = array_values( unpack( 'C*', $answers_raw ) ?: [] );
            return array_map( static fn ( int $value ): ?int => 255 === $value ? null : $value, $values );
        }

        $saved_answers = $decoded['answers'] ?? null;
        if ( ! is_string( $saved_answers ) || $answer_count * $answer_width !== strlen( $saved_answers ) ) {
            return null;
        }

        $values = [];
        for ( $index = 0; $index < $answer_count; $index++ ) {
            $answer = substr( $saved_answers, $index * $answer_width, $answer_width );
            $values[] = str_repeat( '-', $answer_width ) === $answer ? null : (int) $answer;
        }
        return $values;
    }

    private static function matches_pauli_answers( string $answers, int $answer_width, int $answer_count ): bool {
        if ( $answer_count * $answer_width !== strlen( $answers ) || 1 !== preg_match( '/\A[0-9-]+\z/', $answers ) ) {
            return false;
        }
        for ( $index = 0; $index < $answer_count; $index++ ) {
            $answer = substr( $answers, $index * $answer_width, $answer_width );
            if ( str_repeat( '-', $answer_width ) === $answer ) {
                continue;
            }
            if ( ! ctype_digit( $answer ) || ( 3 === $answer_width && (int) $answer > 198 ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<int, int> $response_ids
     * @return array{success: bool, result_id?: int, score?: int, error?: string}
     */
    public function complete_pauli_assessment( int $candidate_id, int $application_id, int $test_id, string $started_at, array $response_ids ): array {
        return $this->complete_psychotest_result( $candidate_id, $application_id, $test_id, $started_at, $response_ids );
    }

    /**
     * @param array<string, int> $answer
     * @return array{success: bool, response_id?: int, error?: string}
     */
    public function save_personality_response( int $candidate_id, int $test_id, int $question_id, int $response_id, array $answer ): array {
        if ( $candidate_id < 1 || $test_id < 1 || $question_id < 1 || ! $this->question_belongs_to_test( $test_id, $question_id ) ) {
            return [ 'success' => false, 'error' => 'Jawaban tes kepribadian tidak valid.' ];
        }
        $answer_json = wp_json_encode( $answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        if ( ! is_string( $answer_json ) || 4000 < strlen( $answer_json ) ) {
            return [ 'success' => false, 'error' => 'Jawaban tes kepribadian tidak dapat diproses.' ];
        }
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $saved = $this->save_psychotest_response( $connection, $candidate_id, $question_id, $response_id, $answer_json, 0.0 );
            $connection->commit();
            return [ 'success' => true, 'response_id' => $saved['response_id'] ];
        } catch ( InvalidArgumentException $exception ) {
            if ( isset( $connection ) && $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => 'Respons tes kepribadian tidak dapat diperbarui.' ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( isset( $connection ) && $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Personality response save failed', $exception );
            return [ 'success' => false, 'error' => 'Jawaban tes kepribadian gagal disimpan ke Oracle.' ];
        }
    }

    /**
     * @param array<int, int> $response_ids
     * @return array{success: bool, result_id?: int, error?: string}
     */
    public function complete_personality_assessment( int $candidate_id, int $application_id, int $test_id, int $started_at, array $response_ids ): array {
        return $this->complete_psychotest_result( $candidate_id, $application_id, $test_id, gmdate( 'Y-m-d H:i:s', $started_at ), $response_ids );
    }

    /**
     * Load the candidate profile and extended form answers for an HR detail view.
     *
     * @return array<string, mixed>|null
     */
    public function get_admin_applicant( string $login_id ): ?array {
        if ( ! ctype_digit( $login_id ) || '0' === $login_id ) {
            return null;
        }
        $rows = $this->fetch_all(
            'SELECT NVL(l.profile_kandidat_login, p.kandidat_id) AS "id", p.kandidat_id AS "profile_id", NVL(p.nama_lengkap, p.nama_kandidat) AS "name", NVL(p.email, l.email) AS "email", NVL(p.nomor_hp, p.nomor_telepon) AS "phone", p.jenis_kelamin AS "gender", p.tempat_lahir AS "birth_place", TO_CHAR(p.tanggal_lahir, \'YYYY-MM-DD\') AS "birth_date", p.alamat_domisili AS "address", p.kota AS "city", p.provinsi AS "province", p.pendidikan AS "education" FROM HRS_PROFIL_KANDIDAT p LEFT JOIN HRS_PROFILE_KANDIDAT_LOGIN l ON l.kandidat_id = p.kandidat_id WHERE l.profile_kandidat_login = :login_id OR p.kandidat_id = :login_id',
            [ 'login_id' => $login_id ]
        );
        if ( empty( $rows[0] ) ) {
            return null;
        }
        $candidate = $rows[0];
        $details = $this->fetch_all(
            'SELECT DATA_PROFIL AS "profile_details" FROM HRS_PROFIL_KANDIDAT_DETAIL WHERE KANDIDAT_ID = :profile_id',
            [ 'profile_id' => $candidate['profile_id'] ]
        );
        $candidate['profile_details'] = ! empty( $details[0]['profile_details'] )
            ? $this->decode_applicant_profile_details( $details[0]['profile_details'] )
            : [];
        return $candidate;
    }

    /**
     * Load an application-specific profile for the authorized HR download route.
     *
     * @return array{application: array<string, mixed>, profile: array<string, mixed>, answers: array<int, array<string, mixed>>, history: array<int, array<string, mixed>>}|null
     */
    public function get_admin_application_profile( string $application_id ): ?array {
        if ( ! ctype_digit( $application_id ) || '0' === $application_id ) {
            return null;
        }

        $psychotest_score_expression = $this->has_psychotest_candidate_score_columns()
            ? '(SELECT MAX(h.nilai) KEEP (DENSE_RANK LAST ORDER BY h.dikumpulkan_pada NULLS FIRST, h.hasil_tes_psikologi NULLS FIRST) FROM HRS_HASIL_TES_PSIKOLOGI h WHERE h.kandidat_id = p.kandidat_id AND h.lamaran_id = l.lamaran_id)'
            : 'CAST(NULL AS NUMBER)';
        $rows = $this->fetch_all(
            'SELECT l.lamaran_id AS "application_id",
                    l.profile_kandidat_id AS "applicant_id",
                    NVL(l.application_token, \'DAW-\' || TO_CHAR(NVL(l.created_at, l.tanggal_melamar), \'YYYY\') || \'-\' || l.lamaran_id) AS "code",
                    TO_CHAR(NVL(l.created_at, l.tanggal_melamar), \'YYYY-MM-DD HH24:MI:SS\') AS "application_date",
                    l.status_terkini AS "application_status",
                    l.status_akhir AS "final_status",
                    d.judul_pekerjaan AS "position",
                    d.nama_departement AS "department",
                    k.nama_dealer AS "dealer",
                    p.kandidat_id AS "candidate_id",
                    NVL(p.nama_lengkap, p.nama_kandidat) AS "candidate_name",
                    NVL(p.email, pkl.email) AS "candidate_email",
                    NVL(p.nomor_hp, p.nomor_telepon) AS "candidate_phone",
                    p.jenis_kelamin AS "gender",
                    p.tempat_lahir AS "birth_place",
                    TO_CHAR(p.tanggal_lahir, \'YYYY-MM-DD\') AS "birth_date",
                    p.alamat_domisili AS "address",
                    p.kota AS "city",
                    p.provinsi AS "province",
                    p.pendidikan AS "education",
                    hr.status_hasil AS "hr_interview_result",
                    hr.rekomendasi AS "hr_recommendation",
                    hr.nama_pewawancara AS "hr_interviewer",
                    hr.catatan_wawancara AS "hr_interview_notes",
                    ' . $psychotest_score_expression . ' AS "psychotest_score",
                    w.status_seleksi AS "user_interview_result",
                    w.rekomendasi AS "user_recommendation",
                    w.nilai_total AS "user_interview_score",
                    w.nama_pewawancara AS "user_interviewer",
                    w.catatan_wawancara AS "user_interview_notes",
                    pd.data_profil AS "profile_details"
             FROM HRS_LAMARAN l
             JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.detail_lowongan_id = l.detail_lowongan_id
             LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.kolom_pendaftaran_id = d.kolom_pendaftaran_id
             JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
             JOIN HRS_PROFIL_KANDIDAT p ON p.kandidat_id = pkl.kandidat_id
             LEFT JOIN HRS_PROFIL_KANDIDAT_DETAIL pd ON pd.kandidat_id = p.kandidat_id
             LEFT JOIN HRS_HASIL_WAWANCARA_HR hr ON hr.lamaran_id = l.lamaran_id
             LEFT JOIN HRS_HASIL_WAWANCARA_USER w ON w.lamaran_id = l.lamaran_id
             WHERE l.lamaran_id = :application_id
               AND ROWNUM = 1',
            [ 'application_id' => $application_id ]
        );
        if ( empty( $rows[0] ) ) {
            return null;
        }

        $application = $rows[0];
        $profile_details = $this->decode_applicant_profile_details( $application['profile_details'] ?? '' );
        unset( $application['profile_details'] );

        return [
            'application' => $application,
            'profile' => [
                'name' => (string) ( $application['candidate_name'] ?? '' ),
                'email' => (string) ( $application['candidate_email'] ?? '' ),
                'phone' => (string) ( $application['candidate_phone'] ?? '' ),
                'gender' => (string) ( $application['gender'] ?? '' ),
                'birth_place' => (string) ( $application['birth_place'] ?? '' ),
                'birth_date' => (string) ( $application['birth_date'] ?? '' ),
                'address' => (string) ( $application['address'] ?? '' ),
                'city' => (string) ( $application['city'] ?? '' ),
                'province' => (string) ( $application['province'] ?? '' ),
                'education' => (string) ( $application['education'] ?? '' ),
                'profile_details' => $profile_details,
            ],
            'answers' => $this->get_admin_application_answers( $application_id ),
            'history' => $this->get_selection_history( $application_id ),
        ];
    }

    /**
     * Load application answers in batches for dashboard summaries.
     *
     * @param array<int, string|int> $application_ids
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function get_admin_application_answers_batch( array $application_ids ): array {
        $this->last_error = null;
        $application_ids = array_values(
            array_unique(
                array_filter(
                    array_map( 'strval', $application_ids ),
                    static fn ( string $id ): bool => ctype_digit( $id ) && '0' !== $id
                )
            )
        );
        $answers_by_application = [];
        $append_rows = static function( array $rows ) use ( &$answers_by_application ): void {
            foreach ( $rows as $row ) {
                $application_id = (string) ( $row['application_id'] ?? '' );
                if ( '' === $application_id ) {
                    continue;
                }
                if ( isset( $row['answer_value'] ) && is_string( $row['answer_value'] ) && preg_match( '/^Resource\s+id\s+#\d+$/i', trim( $row['answer_value'] ) ) ) {
                    $row['answer_value'] = '';
                }
                unset( $row['application_id'] );
                $answers_by_application[ $application_id ][] = $row;
            }
        };

        foreach ( array_chunk( $application_ids, 900 ) as $id_chunk ) {
            $placeholders = [];
            $bindings     = [];
            foreach ( $id_chunk as $index => $application_id ) {
                $placeholder              = 'application_id_' . $index;
                $placeholders[]           = ':' . $placeholder;
                $bindings[ $placeholder ] = $application_id;
            }

            $rows = $this->fetch_all(
                'SELECT s.LAMARAN_ID AS "application_id", a.FIELD_KEY AS "field_key", a.FIELD_TITLE AS "field_title", a.FIELD_TYPE AS "field_type", a.ANSWER_VALUE AS "answer_value", a.FILE_NAME AS "file_name" FROM RECRUIT_FORM_ANSWERS a JOIN RECRUIT_FORM_SUBMISSIONS s ON s.SUBMISSION_ID = a.SUBMISSION_ID WHERE s.LAMARAN_ID IN (' . implode( ', ', $placeholders ) . ') ORDER BY s.LAMARAN_ID, s.SUBMISSION_ID DESC, a.FIELD_KEY',
                $bindings
            );
            $append_rows( $rows );
        }

        $missing_application_ids = array_values(
            array_filter(
                $application_ids,
                static fn ( string $application_id ): bool => ! isset( $answers_by_application[ $application_id ] )
            )
        );
        foreach ( array_chunk( $missing_application_ids, 900 ) as $id_chunk ) {
            $placeholders = [];
            $bindings     = [];
            foreach ( $id_chunk as $index => $application_id ) {
                $placeholder              = 'application_id_' . $index;
                $placeholders[]           = ':' . $placeholder;
                $bindings[ $placeholder ] = $application_id;
            }

            $legacy_rows = $this->fetch_all(
                'SELECT l.LAMARAN_ID AS "application_id", a.FIELD_KEY AS "field_key", a.FIELD_TITLE AS "field_title", a.FIELD_TYPE AS "field_type", a.ANSWER_VALUE AS "answer_value", a.FILE_NAME AS "file_name" FROM HRS_LAMARAN l JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.PROFILE_KANDIDAT_LOGIN = l.PROFILE_KANDIDAT_ID JOIN RECRUIT_FORM_SUBMISSIONS s ON s.SOURCE_VACANCY_ID = l.DETAIL_LOWONGAN_ID JOIN RECRUIT_FORM_ANSWERS a ON a.SUBMISSION_ID = s.SUBMISSION_ID WHERE l.LAMARAN_ID IN (' . implode( ', ', $placeholders ) . ') AND LOWER(TRIM(s.APPLICANT_EMAIL)) = LOWER(TRIM(pkl.EMAIL)) ORDER BY l.LAMARAN_ID, s.SUBMISSION_ID DESC, a.FIELD_KEY',
                $bindings
            );
            $append_rows( $legacy_rows );
        }

        $missing_application_ids = array_values(
            array_filter(
                $application_ids,
                static fn ( string $application_id ): bool => ! isset( $answers_by_application[ $application_id ] )
            )
        );
        foreach ( array_chunk( $missing_application_ids, 900 ) as $id_chunk ) {
            $placeholders = [];
            $bindings     = [];
            foreach ( $id_chunk as $index => $application_id ) {
                $placeholder              = 'application_id_' . $index;
                $placeholders[]           = ':' . $placeholder;
                $bindings[ $placeholder ] = $application_id;
            }

            $profile_rows = $this->fetch_all(
                'SELECT l.LAMARAN_ID AS "application_id", l.DETAIL_LOWONGAN_ID AS "vacancy_id", details.DATA_PROFIL AS "profile_details" FROM HRS_LAMARAN l JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.PROFILE_KANDIDAT_LOGIN = l.PROFILE_KANDIDAT_ID JOIN HRS_PROFIL_KANDIDAT_DETAIL details ON details.KANDIDAT_ID = pkl.KANDIDAT_ID WHERE l.LAMARAN_ID IN (' . implode( ', ', $placeholders ) . ')',
                $bindings
            );
            foreach ( $profile_rows as $profile_row ) {
                $application_id = (string) ( $profile_row['application_id'] ?? '' );
                $profile_details = $this->decode_applicant_profile_details( $profile_row['profile_details'] ?? null );
                $vacancy_id = (string) ( $profile_row['vacancy_id'] ?? '' );
                $legacy_answers = $profile_details['applications'][ $vacancy_id ]['answers'] ?? null;
                if ( ! is_array( $legacy_answers ) || empty( $legacy_answers ) ) {
                    $legacy_answers = $profile_details['application_answers'] ?? [];
                    if ( ! is_array( $legacy_answers ) ) {
                        continue;
                    }
                    foreach ( $legacy_answers as $field_key => $value ) {
                        $answers_by_application[ $application_id ][] = [
                            'field_key'    => (string) $field_key,
                            'field_title'  => ucwords( str_replace( '_', ' ', (string) $field_key ) ),
                            'field_type'   => 'text',
                            'answer_value' => is_scalar( $value ) ? (string) $value : ( is_array( $value ) ? json_encode( $value ) : '' ),
                            'file_name'    => null,
                        ];
                    }
                    continue;
                }
                foreach ( $legacy_answers as $answer ) {
                    if ( ! is_array( $answer ) ) {
                        continue;
                    }
                    $value = $answer['value'] ?? '';
                    $answers_by_application[ $application_id ][] = [
                        'field_key'    => (string) ( $answer['key'] ?? '' ),
                        'field_title'  => (string) ( $answer['title'] ?? $answer['key'] ?? '' ),
                        'field_type'   => (string) ( $answer['type'] ?? 'text' ),
                        'answer_value' => is_scalar( $value ) ? (string) $value : '',
                        'file_name'    => 'file' === ( $answer['type'] ?? '' ) && is_scalar( $value ) ? (string) $value : null,
                    ];
                }
            }
        }

        return $answers_by_application;
    }

    /** @return array<int, array<string, mixed>> */
    public function get_admin_application_answers( string $application_id ): array {
        if ( ! ctype_digit( $application_id ) || '0' === $application_id ) {
            return [];
        }
        $this->last_error = null;

        $clean_answers = static function( array $items ): array {
            foreach ( $items as &$item ) {
                if ( isset( $item['answer_value'] ) && is_string( $item['answer_value'] ) && preg_match( '/^Resource\s+id\s+#\d+$/i', trim( $item['answer_value'] ) ) ) {
                    $item['answer_value'] = '';
                }
            }
            unset( $item );
            return $items;
        };

        // Prefer the direct application link; retain the legacy lookup for older snapshots.
        $answers = $this->fetch_all(
            'SELECT a.FIELD_KEY AS "field_key", a.FIELD_TITLE AS "field_title", a.FIELD_TYPE AS "field_type", a.ANSWER_VALUE AS "answer_value", a.FILE_NAME AS "file_name" FROM RECRUIT_FORM_ANSWERS a JOIN RECRUIT_FORM_SUBMISSIONS s ON s.SUBMISSION_ID = a.SUBMISSION_ID WHERE s.LAMARAN_ID = :application_id ORDER BY a.SUBMISSION_ID DESC, a.FIELD_KEY',
            [ 'application_id' => $application_id ]
        );
        if ( ! empty( $answers ) ) {
            return $clean_answers( $answers );
        }

        $answers = $this->fetch_all(
            'SELECT a.FIELD_KEY AS "field_key", a.FIELD_TITLE AS "field_title", a.FIELD_TYPE AS "field_type", a.ANSWER_VALUE AS "answer_value", a.FILE_NAME AS "file_name" FROM RECRUIT_FORM_ANSWERS a JOIN RECRUIT_FORM_SUBMISSIONS s ON s.SUBMISSION_ID = a.SUBMISSION_ID JOIN HRS_LAMARAN l ON l.LAMARAN_ID = :application_id AND s.SOURCE_VACANCY_ID = l.DETAIL_LOWONGAN_ID JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.PROFILE_KANDIDAT_LOGIN = l.PROFILE_KANDIDAT_ID WHERE LOWER(TRIM(s.APPLICANT_EMAIL)) = LOWER(TRIM(pkl.EMAIL)) ORDER BY a.SUBMISSION_ID DESC, a.FIELD_KEY',
            [ 'application_id' => $application_id ]
        );
        if ( ! empty( $answers ) ) {
            return $clean_answers( $answers );
        }

        // Fallback to DATA_PROFIL in HRS_PROFIL_KANDIDAT_DETAIL
        $app_rows = $this->fetch_all(
            'SELECT l.DETAIL_LOWONGAN_ID AS "vacancy_id", pkl.KANDIDAT_ID AS "profile_id" FROM HRS_LAMARAN l JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.PROFILE_KANDIDAT_LOGIN = l.PROFILE_KANDIDAT_ID WHERE l.LAMARAN_ID = :application_id',
            [ 'application_id' => $application_id ]
        );
        if ( empty( $app_rows[0]['profile_id'] ) ) {
            return [];
        }
        $profile_id = (string) $app_rows[0]['profile_id'];
        $vacancy_id = (string) ( $app_rows[0]['vacancy_id'] ?? '' );

        $details_rows = $this->fetch_all(
            'SELECT DATA_PROFIL AS "profile_details" FROM HRS_PROFIL_KANDIDAT_DETAIL WHERE KANDIDAT_ID = :profile_id',
            [ 'profile_id' => $profile_id ]
        );
        if ( empty( $details_rows[0]['profile_details'] ) ) {
            return [];
        }
        $profile_details = $this->decode_applicant_profile_details( $details_rows[0]['profile_details'] );

        $app_answers = $profile_details['applications'][ $vacancy_id ]['answers'] ?? null;
        if ( is_array( $app_answers ) && ! empty( $app_answers ) ) {
            $formatted = [];
            foreach ( $app_answers as $ans ) {
                $formatted[] = [
                    'field_key'    => (string) ( $ans['key'] ?? '' ),
                    'field_title'  => (string) ( $ans['title'] ?? $ans['key'] ?? '' ),
                    'field_type'   => (string) ( $ans['type'] ?? 'text' ),
                    'answer_value' => (string) ( $ans['value'] ?? '' ),
                    'file_name'    => ( 'file' === ( $ans['type'] ?? '' ) ) ? (string) ( $ans['value'] ?? '' ) : null,
                ];
            }
            return $formatted;
        }

        if ( ! empty( $profile_details['application_answers'] ) && is_array( $profile_details['application_answers'] ) ) {
            $formatted = [];
            foreach ( $profile_details['application_answers'] as $k => $v ) {
                $formatted[] = [
                    'field_key'    => (string) $k,
                    'field_title'  => ucwords( str_replace( '_', ' ', (string) $k ) ),
                    'field_type'   => 'text',
                    'answer_value' => is_scalar( $v ) ? (string) $v : ( is_array( $v ) ? json_encode( $v ) : '' ),
                    'file_name'    => null,
                ];
            }
            return $formatted;
        }

        return [];
    }

    /**
     * Limit department profile answers to education and requested document fields.
     *
     * @param array<int, array<string, mixed>> $answers
     * @return array<int, array<string, mixed>>
     */
    private function get_department_profile_answers( array $answers ): array {
        return array_values(
            array_filter(
                $answers,
                static function ( array $answer ): bool {
                    $key = (string) ( $answer['field_key'] ?? '' );
                    if ( preg_match( '/\Apendidikan_formal_\d+_(?:tingkat|nama_sekolah|program_studi|ipk|tahun_lulus)\z/i', $key ) ) {
                        return true;
                    }

                    $title = (string) ( $answer['field_title'] ?? '' );
                    return 'file' === strtolower( trim( (string) ( $answer['field_type'] ?? '' ) ) )
                        && preg_match( '/\b(?:CV|curriculum vitae|resume|KTP|ijazah|sertifikat|certificate|transkrip)\b/i', $title );
                }
            )
        );
    }

    /**
     * Load one submitted file only when the active department account owns the assignment.
     *
     * @return array{file_name: string, mime_type: string, file_size: int, file_content: string}|null
     */
    public function get_user_department_application_document( string $application_id, int $account_id, string $field_key ): ?array {
        if (
            ! ctype_digit( $application_id )
            || '0' === $application_id
            || $account_id < 1
            || ! preg_match( '/\A[a-zA-Z0-9_]{1,100}\z/', $field_key )
        ) {
            return null;
        }

        $rows = $this->fetch_all(
            'SELECT * FROM (
                 SELECT a.FILE_NAME AS "file_name",
                        a.FILE_MIME_TYPE AS "mime_type",
                        a.FILE_SIZE AS "file_size",
                        a.FILE_CONTENT AS "file_content"
                 FROM HRS_LAMARAN l
                 JOIN HRS_HASIL_WAWANCARA_HR hr ON hr.lamaran_id = l.lamaran_id
                 JOIN HRS_ROLE_AKSES u ON u.role_akses_id = hr.role_akses_id
                 JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.profile_kandidat_login = l.profile_kandidat_id
                 JOIN RECRUIT_FORM_SUBMISSIONS s
                   ON s.lamaran_id = l.lamaran_id
                   OR (
                        s.lamaran_id IS NULL
                        AND s.source_vacancy_id = l.detail_lowongan_id
                        AND LOWER(TRIM(s.applicant_email)) = LOWER(TRIM(pkl.email))
                   )
                 JOIN RECRUIT_FORM_ANSWERS a ON a.submission_id = s.submission_id
                 WHERE l.lamaran_id = :application_id
                   AND hr.status_hasil = \'LOLOS\'
                   AND hr.role_akses_id = :account_id
                   AND u.peran = \'KEPALA_DEPARTEMEN\'
                   AND UPPER(TRIM(u.status_akun)) = \'ACTIVE\'
                   AND a.field_type = \'file\'
                   AND REGEXP_LIKE(a.field_title, \'(CV|CURRICULUM VITAE|RESUME|KTP|IJAZAH|SERTIFIKAT|CERTIFICATE|TRANSKRIP)\', \'i\')
                   AND a.field_key = :field_key
                   AND a.file_content IS NOT NULL
                 ORDER BY CASE WHEN s.lamaran_id = l.lamaran_id THEN 0 ELSE 1 END, s.submission_id DESC
             ) WHERE ROWNUM = 1',
            [
                'application_id' => $application_id,
                'account_id' => $account_id,
                'field_key' => $field_key,
            ]
        );
        if ( empty( $rows[0] ) ) {
            return null;
        }

        return [
            'file_name' => (string) ( $rows[0]['file_name'] ?? '' ),
            'mime_type' => (string) ( $rows[0]['mime_type'] ?? ''),
            'file_size' => (int) ( $rows[0]['file_size'] ?? 0 ),
            'file_content' => (string) ( $rows[0]['file_content'] ?? ''),
        ];
    }

    /**
     * @param array<int, string|int> $application_ids
     * @return array<string, string>
     */
    public function get_application_acceptance_dates( array $application_ids ): array {
        $this->last_error = null;
        $application_ids = array_values(
            array_unique(
                array_filter(
                    array_map( 'strval', $application_ids ),
                    static fn ( string $id ): bool => ctype_digit( $id ) && '0' !== $id
                )
            )
        );
        $acceptance_dates = [];

        foreach ( array_chunk( $application_ids, 900 ) as $id_chunk ) {
            $placeholders = [];
            $bindings     = [];
            foreach ( $id_chunk as $index => $application_id ) {
                $placeholder              = 'application_id_' . $index;
                $placeholders[]           = ':' . $placeholder;
                $bindings[ $placeholder ] = $application_id;
            }

            $rows = $this->fetch_all(
                'SELECT LAMARAN_ID AS "application_id", TO_CHAR(MAX(TANGGAL_STATUS), \'YYYY-MM-DD\') AS "accepted_at" FROM HRS_RIWAYAT_STATUS_PELAMAR WHERE LAMARAN_ID IN (' . implode( ', ', $placeholders ) . ') AND UPPER(TRIM(STATUS_SELEKSI)) IN (\'DITERIMA\', \'ACCEPTED\', \'LOLOS\') GROUP BY LAMARAN_ID',
                $bindings
            );
            foreach ( $rows as $row ) {
                $application_id = (string) ( $row['application_id'] ?? '' );
                $accepted_at    = (string) ( $row['accepted_at'] ?? '' );
                if ( '' !== $application_id && '' !== $accepted_at ) {
                    $acceptance_dates[ $application_id ] = $accepted_at;
                }
            }
        }

        return $acceptance_dates;
    }

    /** @return array<int, array<string, string>> */
    public function get_selection_history( string $application_id ): array {
        if ( ! ctype_digit( $application_id ) || '0' === $application_id ) {
            return [];
        }
        return $this->fetch_all(
            'SELECT RIWAYAT_STATUS_ID AS "id", TAHAP_SELEKSI AS "stage", STATUS_SELEKSI AS "status", TO_CHAR(TANGGAL_STATUS, \'YYYY-MM-DD HH24:MI:SS\') AS "date", KETERANGAN_PELAMAR AS "note" FROM HRS_RIWAYAT_STATUS_PELAMAR WHERE LAMARAN_ID = :app_id ORDER BY TANGGAL_STATUS DESC, RIWAYAT_STATUS_ID DESC',
            [ 'app_id' => $application_id ]
        );
    }

    /**
     * Update an application and append the event consumed by the candidate tracker.
     *
     * @return array{success: bool, error?: string}
     */
    public function update_application_status( string $application_id, string $status, string $stage, string $note ): array {
        if ( ! ctype_digit( $application_id ) || '0' === $application_id || '' === trim( $status ) ) {
            return [ 'success' => false, 'error' => 'Status lamaran tidak valid.' ];
        }
        $normalized = strtoupper( trim( $status ) );
        if ( in_array( $normalized, [ 'ACCEPTED', 'LOLOS', 'DITERIMA' ], true ) ) {
            $normalized = 'DITERIMA';
        } elseif ( in_array( $normalized, [ 'REJECTED', 'TIDAK_LOLOS', 'FAILED', 'DITOLAK' ], true ) ) {
            $normalized = 'DITOLAK';
        } elseif ( in_array( $normalized, [ 'ADMINISTRASI', 'SCREENING', 'SUBMITTED' ], true ) ) {
            $normalized = 'ADMINISTRASI';
        }
        $allowed_statuses = [ 'PSIKOTES', 'INTERVIEW_HR', 'INTERVIEW_USER', 'FINAL', 'DITERIMA', 'DITOLAK' ];
        if ( ! in_array( $normalized, $allowed_statuses, true ) ) {
            return [ 'success' => false, 'error' => 'Status lamaran tidak dikenal.' ];
        }

        $stage = strtoupper( trim( $stage ) );

        $stage_map = [
            'SUBMITTED'      => 'ADMINISTRASI',
            'SCREENING'      => 'ADMINISTRASI',
            'ADMINISTRASI'   => 'ADMINISTRASI',
            'PSIKOTES'       => 'PSIKOTES',
            'INTERVIEW_HR'   => 'INTERVIEW_HR',
            'INTERVIEW_USER' => 'INTERVIEW_USER',
            'FINAL'          => 'FINAL',
            'DITERIMA'       => 'FINAL',
            'DITOLAK'        => 'FINAL',
        ];
        $effective_stage = '' !== trim( $stage ) ? strtoupper( trim( $stage ) ) : ( $stage_map[ $normalized ] ?? 'ADMINISTRASI' );

        $note = trim( $note );
        if ( 'INTERVIEW_USER' === $normalized && '' === $note ) {
            $note = 'Lolos HR; lanjut wawancara departemen. Jadwal diinformasikan departemen.';
        }
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $current_status_query = $connection->prepare(
                'SELECT UPPER(TRIM(STATUS_TERKINI)) FROM HRS_LAMARAN WHERE LAMARAN_ID = :application_id FOR UPDATE'
            );
            $current_status_query->execute( [ 'application_id' => $application_id ] );
            $current_status = $current_status_query->fetchColumn();
            if ( false === $current_status ) {
                throw new InvalidArgumentException( 'Application not found.' );
            }
            if ( ! in_array( $current_status, [ 'SUBMITTED', 'SCREENING', 'ADMINISTRASI', 'PSIKOTES', 'INTERVIEW_HR', 'INTERVIEW_USER', 'FINAL' ], true ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Lamaran sudah selesai atau tidak dalam status aktif.' ];
            }
            $current_stage = in_array( $current_status, [ 'SUBMITTED', 'SCREENING' ], true ) ? 'ADMINISTRASI' : $current_status;
            $expected_next_stage = [
                'SUBMITTED' => 'PSIKOTES',
                'SCREENING' => 'PSIKOTES',
                'ADMINISTRASI' => 'PSIKOTES',
                'PSIKOTES' => 'INTERVIEW_HR',
                'INTERVIEW_HR' => 'INTERVIEW_USER',
                'INTERVIEW_USER' => 'FINAL',
                'FINAL' => 'DITERIMA',
            ][ $current_status ] ?? '';
            if ( 'DITOLAK' === $normalized ) {
                if ( '' !== $stage && strtoupper( trim( $stage ) ) !== $current_stage ) {
                    $connection->rollBack();
                    return [ 'success' => false, 'error' => 'Keputusan harus disimpan pada tahap seleksi yang sedang berjalan.' ];
                }
                $effective_stage = $current_stage;
            } elseif ( 'DITERIMA' === $normalized && in_array( $current_status, [ 'INTERVIEW_USER', 'FINAL' ], true ) ) {
                $effective_stage = 'FINAL';
            } elseif ( $normalized !== $expected_next_stage && ( '' === $stage || strtoupper( trim( $stage ) ) !== $expected_next_stage ) ) {
                $connection->rollBack();
                return [ 'success' => false, 'error' => 'Kandidat hanya dapat dilanjutkan ke tahap seleksi berikutnya.' ];
            } else {
                $effective_stage = '' !== $expected_next_stage ? $expected_next_stage : $normalized;
            }
            if ( 'INTERVIEW_HR' === $normalized ) {
                if ( ! $this->has_psychotest_candidate_score_columns() ) {
                    $connection->rollBack();
                    return [ 'success' => false, 'error' => 'Hasil psikotes lamaran belum dapat diverifikasi. Status Wawancara HR tidak dapat disimpan.' ];
                }
                if ( ! $this->application_has_completed_psychotest( $connection, $application_id ) ) {
                    $connection->rollBack();
                    return [ 'success' => false, 'error' => 'Hasil psikotes untuk lamaran ini belum tercatat. Wawancara HR hanya dapat dimulai setelah psikotes selesai.' ];
                }
            }
            $update = $connection->prepare(
                'UPDATE HRS_LAMARAN SET STATUS_TERKINI = :status_value, STATUS_AKHIR = CASE WHEN :is_final = 1 THEN :final_status ELSE STATUS_AKHIR END, UPDATED_AT = CURRENT_TIMESTAMP WHERE LAMARAN_ID = :application_id'
            );
            $is_final = in_array( $normalized, [ 'DITERIMA', 'DITOLAK' ], true ) ? 1 : 0;
            $update->execute( [ 'status_value' => $normalized, 'is_final' => $is_final, 'final_status' => $normalized, 'application_id' => $application_id ] );
            if ( 1 !== $update->rowCount() ) {
                throw new InvalidArgumentException( 'Application not found.' );
            }
            if ( 'PSIKOTES' === $normalized && 'PSIKOTES' === $effective_stage ) {
                $candidate_query = $connection->prepare(
                    'SELECT pkl.KANDIDAT_ID FROM HRS_LAMARAN l JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.PROFILE_KANDIDAT_LOGIN = l.PROFILE_KANDIDAT_ID WHERE l.LAMARAN_ID = :application_id'
                );
                $candidate_query->execute( [ 'application_id' => $application_id ] );
                $candidate_profile_id = absint( $candidate_query->fetchColumn() );
                if ( $candidate_profile_id > 0 ) {
                    $profile_query = $connection->prepare(
                        'SELECT DATA_PROFIL FROM HRS_PROFIL_KANDIDAT_DETAIL WHERE KANDIDAT_ID = :candidate_id FOR UPDATE'
                    );
                    $profile_query->execute( [ 'candidate_id' => $candidate_profile_id ] );
                    $profile_json = $this->oracle_lob_to_string( $profile_query->fetchColumn() );
                    $profile_details = [];
                    if ( '' !== trim( $profile_json ) ) {
                        $decoded_profile_details = json_decode( $profile_json, true );
                        if ( ! is_array( $decoded_profile_details ) ) {
                            throw new RuntimeException( 'Candidate profile details could not be decoded for psychotest mode assignment.' );
                        }
                        $profile_details = $decoded_profile_details;
                    }
                    $mode_by_application = is_array( $profile_details['psychotest_mode_by_application'] ?? null )
                        ? $profile_details['psychotest_mode_by_application']
                        : [];
                    $saved_mode = strtolower( trim( (string) ( $mode_by_application[ $application_id ] ?? '' ) ) );
                    if ( ! in_array( $saved_mode, [ 'online', 'offline' ], true ) ) {
                        $settings = (array) get_option( 'recruitment_psychotest_settings', [] );
                        $configured_mode = strtolower( trim( (string) ( $settings['mode'] ?? 'offline' ) ) );
                        $mode_by_application[ $application_id ] = in_array( $configured_mode, [ 'online', 'offline' ], true )
                            ? $configured_mode
                            : 'offline';
                        $profile_details['psychotest_mode_by_application'] = $mode_by_application;
                        $this->save_applicant_profile_details( $connection, (string) $candidate_profile_id, $profile_details );
                    }
                }
            }
            $history = $connection->prepare(
                'INSERT INTO HRS_RIWAYAT_STATUS_PELAMAR (LAMARAN_ID, TAHAP_SELEKSI, STATUS_SELEKSI, TANGGAL_STATUS, KETERANGAN_PELAMAR) VALUES (:application_id, :stage, :status, CURRENT_TIMESTAMP, :note)'
            );
            $history->execute(
                [
                    'application_id' => $application_id,
                    'stage' => strtoupper( function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $effective_stage ) : trim( strip_tags( $effective_stage ) ) ),
                    'status' => $normalized,
                    'note' => function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( $note ) : trim( strip_tags( $note ) ),
                ]
            );
            $connection->commit();
            return [ 'success' => true ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => 'Lamaran tidak ditemukan.' ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_oracle_failure( 'Application status update failed', $exception );
            return [ 'success' => false, 'error' => 'Status lamaran gagal disimpan.' ];
        }
    }

    /**
     * Persist an application and its public token in one transaction.
     *
     * The unique index on daw_applications.application_token is the final
     * race-safe guard; a duplicate token causes this method to retry.
     *
     * @param array<string, mixed> $payload
     * @return array{success: bool, token?: string, error?: string}
     */
    public function save_application( array $payload ): array {
        for ( $attempt = 0; $attempt < 3; $attempt++ ) {
            try {
                $token = $this->generate_application_token();
                $connection = $this->get_connection();
                $connection->beginTransaction();

                $applicant = $payload['applicant'];
                $statement = $connection->prepare(
                    'INSERT INTO daw_applicants (name, email, phone, created_at) VALUES (:name, :email, :phone, CURRENT_TIMESTAMP)'
                );
                $statement->execute(
                    [
                        'name'  => $applicant['full_name'],
                        'email' => $applicant['email'],
                        'phone' => $applicant['phone'],
                    ]
                );
                $applicant_id = (int) $connection->lastInsertId();

                $statement = $connection->prepare(
                    'INSERT INTO daw_applications (vacancy_id, applicant_id, application_token, status, created_at) VALUES (:vacancy_id, :applicant_id, :application_token, :status, CURRENT_TIMESTAMP)'
                );
                $statement->execute(
                    [
                        'vacancy_id'       => $payload['application']['vacancy_id'],
                        'applicant_id'     => $applicant_id,
                        'application_token' => $token,
                        'status'           => $payload['application']['status'],
                    ]
                );

                $connection->commit();
                return [ 'success' => true, 'token' => $token ];
            } catch ( PDOException $exception ) {
                if ( isset( $connection ) && $connection->inTransaction() ) {
                    $connection->rollBack();
                }
                if ( $this->is_unique_violation( $exception ) ) {
                    continue;
                }
                error_log( 'Recruitment application save failed: ' . $exception->getMessage() );
                return [ 'success' => false, 'error' => 'Data lamaran gagal disimpan. Silakan coba lagi.' ];
            } catch ( RuntimeException $exception ) {
                $this->log_error( 'Recruitment application save failed', $exception );
                return [ 'success' => false, 'error' => 'Koneksi database belum tersedia. Silakan coba lagi nanti.' ];
            }
        }

        return [ 'success' => false, 'error' => 'Token lamaran gagal dibuat unik. Silakan coba lagi.' ];
    }

    /** @return array<string, mixed>|null */
    public function find_application_by_token( string $token, string $contact = '' ): ?array {
        $rows = $this->fetch_all(
            'SELECT a.id, a.application_token AS token, a.status, a.created_at, p.name, p.email FROM daw_applications a JOIN daw_applicants p ON p.id = a.applicant_id WHERE a.application_token = :token AND (:contact_email = \'\' OR LOWER(p.email) = LOWER(:contact_email) OR p.phone = :contact_phone)',
            [ 'token' => $token, 'contact_email' => $contact, 'contact_phone' => $contact ]
        );
        return $rows[0] ?? null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_interview_slots_for_month( string $type, ?int $department_id, string $month ): array {
        if ( ! in_array( $type, [ 'INTERVIEW_HR', 'INTERVIEW_USER' ], true ) || ( 'INTERVIEW_USER' === $type && ( ! $department_id || $department_id < 1 ) ) ) {
            return [];
        }

        $month_start = DateTimeImmutable::createFromFormat( '!Y-m-d', $month . '-01', wp_timezone() );
        if ( ! $month_start || $month_start->format( 'Y-m' ) !== $month ) {
            return [];
        }

        $this->last_error = null;
        return $this->fetch_all(
            'SELECT s.SLOT_WAWANCARA_ID AS "slot_id",
                    TO_CHAR(s.START_AT, \'YYYY-MM-DD\') AS "slot_date",
                    TO_CHAR(s.START_AT, \'HH24:MI\') AS "start_time",
                    TO_CHAR(s.ENDS_AT, \'HH24:MI\') AS "end_time",
                    s.ZONA_WAKTU AS "timezone",
                    s.METODE_WAWANCARA AS "method",
                    s.LOKASI AS "location",
                    s.MEETING_URL AS "meeting_url",
                    s.KAPASITAS AS "capacity",
                    s.NAMA_PEWAWANCARA AS "interviewer",
                    COUNT(CASE WHEN UPPER(TRIM(b.STATUS_PEMESANAN)) = \'CONFIRMED\' THEN 1 END) AS "booked"
             FROM HRS_SLOT_WAWANCARA s
             LEFT JOIN HRS_BOOKING_INTERVIEW b ON b.SLOT_WAWANCARA_ID = s.SLOT_WAWANCARA_ID
             WHERE s.JENIS_WAWANCARA = :type
               AND (s.DEPARTEMEN_ID = :department_id OR (:is_hr = 1 AND s.DEPARTEMEN_ID IS NULL))
               AND s.START_AT >= TO_TIMESTAMP(:month_start, \'YYYY-MM-DD\')
               AND s.START_AT < TO_TIMESTAMP(:month_end, \'YYYY-MM-DD\')
             GROUP BY s.SLOT_WAWANCARA_ID, s.START_AT, s.ENDS_AT, s.ZONA_WAKTU,
                      s.METODE_WAWANCARA, s.LOKASI, s.MEETING_URL, s.KAPASITAS, s.NAMA_PEWAWANCARA
             ORDER BY s.START_AT, s.SLOT_WAWANCARA_ID',
            [
                'type' => $type,
                'department_id' => $department_id,
                'is_hr' => 'INTERVIEW_HR' === $type ? 1 : 0,
                'month_start' => $month_start->format( 'Y-m-d' ),
                'month_end' => $month_start->modify( 'first day of next month' )->format( 'Y-m-d' ),
            ]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_interview_bookings_for_month( string $type, ?int $department_id, string $month ): array {
        if ( ! in_array( $type, [ 'INTERVIEW_HR', 'INTERVIEW_USER' ], true ) || ( 'INTERVIEW_USER' === $type && ( ! $department_id || $department_id < 1 ) ) ) {
            return [];
        }
        $month_start = DateTimeImmutable::createFromFormat( '!Y-m-d', $month . '-01', wp_timezone() );
        if ( ! $month_start || $month_start->format( 'Y-m' ) !== $month ) {
            return [];
        }
        $this->last_error = null;
        return $this->fetch_all(
            'SELECT s.SLOT_WAWANCARA_ID AS "slot_id",
                    l.LAMARAN_ID AS "application_id",
                    NVL(p.NAMA_LENGKAP, p.NAMA_KANDIDAT) AS "candidate_name",
                    TO_CHAR(b.WAKTU_PEMESANAN, \'YYYY-MM-DD HH24:MI\') AS "booked_at"
             FROM HRS_BOOKING_INTERVIEW b
             JOIN HRS_SLOT_WAWANCARA s ON s.SLOT_WAWANCARA_ID = b.SLOT_WAWANCARA_ID
             JOIN HRS_LAMARAN l ON l.LAMARAN_ID = b.LAMARAN_ID
             JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.PROFILE_KANDIDAT_LOGIN = l.PROFILE_KANDIDAT_ID
             JOIN HRS_PROFIL_KANDIDAT p ON p.KANDIDAT_ID = pkl.KANDIDAT_ID
             WHERE s.JENIS_WAWANCARA = :type
               AND (s.DEPARTEMEN_ID = :department_id OR (:is_hr = 1 AND s.DEPARTEMEN_ID IS NULL))
               AND s.START_AT >= TO_TIMESTAMP(:month_start, \'YYYY-MM-DD\')
               AND s.START_AT < TO_TIMESTAMP(:month_end, \'YYYY-MM-DD\')
               AND UPPER(TRIM(b.STATUS_PEMESANAN)) = \'CONFIRMED\'
             ORDER BY s.START_AT, b.WAKTU_PEMESANAN, l.LAMARAN_ID',
            [
                'type' => $type,
                'department_id' => $department_id,
                'is_hr' => 'INTERVIEW_HR' === $type ? 1 : 0,
                'month_start' => $month_start->format( 'Y-m-d' ),
                'month_end' => $month_start->modify( 'first day of next month' )->format( 'Y-m-d' ),
            ]
        );
    }

    /**
     * @param array<int, string> $dates
     * @param array<int, array<string, mixed>> $slots
     * @return array{success: bool, error?: string}
     */
    public function create_interview_slots( string $type, ?int $department_id, array $dates, array $slots, string $timezone ): array {
        if ( ! in_array( $type, [ 'INTERVIEW_HR', 'INTERVIEW_USER' ], true ) || ( 'INTERVIEW_USER' === $type && ( ! $department_id || $department_id < 1 ) ) ) {
            return [ 'success' => false, 'error' => 'Jenis wawancara atau departemen tidak valid.' ];
        }
        if ( empty( $dates ) || empty( $slots ) || count( $dates ) > 31 || count( $slots ) > 20 ) {
            return [ 'success' => false, 'error' => 'Pilih setidaknya satu tanggal dan slot wawancara.' ];
        }

        $timezone_object = wp_timezone();
        $now = new DateTimeImmutable( 'now', $timezone_object );
        $prepared = [];
        foreach ( array_values( array_unique( $dates ) ) as $date ) {
            $date_value = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $timezone_object );
            if ( ! $date_value || $date_value->format( 'Y-m-d' ) !== $date || $date_value < $now->setTime( 0, 0 ) ) {
                return [ 'success' => false, 'error' => 'Tanggal wawancara tidak valid atau sudah lewat.' ];
            }
            foreach ( $slots as $slot ) {
                $normalized = $this->normalize_interview_slot( $date, $slot, $timezone_object, $now );
                if ( ! $normalized ) {
                    return [ 'success' => false, 'error' => 'Periksa waktu, kapasitas, metode, dan detail setiap slot.' ];
                }
                foreach ( $prepared as $existing ) {
                    if ( $existing['date'] === $date && $normalized['start'] < $existing['end'] && $normalized['end'] > $existing['start'] ) {
                        return [ 'success' => false, 'error' => 'Slot pada tanggal yang sama tidak boleh bertumpang tindih.' ];
                    }
                }
                $prepared[] = $normalized;
            }
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $connection->exec( 'LOCK TABLE HRS_SLOT_WAWANCARA IN EXCLUSIVE MODE' );
            $insert = $connection->prepare(
                'INSERT INTO HRS_SLOT_WAWANCARA
                    (START_AT, ENDS_AT, ZONA_WAKTU, METODE_WAWANCARA, LOKASI, KAPASITAS, NAMA_PEWAWANCARA, MEETING_URL, JENIS_WAWANCARA, DEPARTEMEN_ID)
                 VALUES
                    (TO_TIMESTAMP(:start_at, \'YYYY-MM-DD HH24:MI:SS\'), TO_TIMESTAMP(:end_at, \'YYYY-MM-DD HH24:MI:SS\'), :timezone, :method, :location, :capacity, :interviewer, :meeting_url, :type, :department_id)'
            );
            foreach ( $prepared as $slot ) {
                if ( $this->interview_slot_overlaps(
                    $connection,
                    $type,
                    $department_id,
                    $slot['date'] . ' ' . $slot['start'],
                    $slot['date'] . ' ' . $slot['end'],
                    0
                ) ) {
                    throw new InvalidArgumentException( 'Slot pada tanggal yang sama tidak boleh bertumpang tindih dengan jadwal lain.' );
                }
                $insert->execute(
                    [
                        'start_at' => $slot['date'] . ' ' . $slot['start'],
                        'end_at' => $slot['date'] . ' ' . $slot['end'],
                        'timezone' => $timezone,
                        'method' => $slot['method'],
                        'location' => $slot['location'],
                        'capacity' => $slot['capacity'],
                        'interviewer' => $slot['interviewer'],
                        'meeting_url' => $slot['meeting_url'],
                        'type' => $type,
                        'department_id' => $department_id,
                    ]
                );
            }
            $connection->commit();
            return [ 'success' => true ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => $exception->getMessage() ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_error( 'Interview schedule creation failed', $exception );
            return [ 'success' => false, 'error' => 'Jadwal wawancara gagal disimpan ke Oracle.' ];
        }
    }

    /**
     * @param array<string, mixed> $slot
     * @return array{success: bool, error?: string}
     */
    public function update_interview_slot( string $slot_id, string $type, ?int $department_id, array $slot ): array {
        if ( ! ctype_digit( $slot_id ) || '0' === $slot_id
            || ! in_array( $type, [ 'INTERVIEW_HR', 'INTERVIEW_USER' ], true )
            || ( 'INTERVIEW_USER' === $type && ( ! $department_id || $department_id < 1 ) ) ) {
            return [ 'success' => false, 'error' => 'Slot wawancara tidak valid.' ];
        }
        $normalized = $this->normalize_interview_slot(
            (string) ( $slot['date'] ?? '' ),
            $slot,
            wp_timezone(),
            new DateTimeImmutable( 'now', wp_timezone() )
        );
        if ( ! $normalized ) {
            return [ 'success' => false, 'error' => 'Periksa waktu, kapasitas, metode, dan detail slot.' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $connection->exec( 'LOCK TABLE HRS_SLOT_WAWANCARA IN EXCLUSIVE MODE' );
            $lock = $connection->prepare(
                'SELECT SLOT_WAWANCARA_ID FROM HRS_SLOT_WAWANCARA
                 WHERE SLOT_WAWANCARA_ID = :slot_id AND JENIS_WAWANCARA = :type
                   AND ((:is_hr = 1 AND DEPARTEMEN_ID IS NULL) OR DEPARTEMEN_ID = :department_id)
                 FOR UPDATE'
            );
            $lock->execute(
                [
                    'slot_id' => (int) $slot_id,
                    'type' => $type,
                    'is_hr' => 'INTERVIEW_HR' === $type ? 1 : 0,
                    'department_id' => $department_id,
                ]
            );
            if ( false === $lock->fetchColumn() ) {
                throw new InvalidArgumentException( 'Slot wawancara tidak ditemukan.' );
            }
            if ( $this->interview_slot_booking_count( $connection, (int) $slot_id ) > 0 ) {
                throw new InvalidArgumentException( 'Slot yang sudah dipesan tidak dapat diubah.' );
            }
            if ( $this->interview_slot_overlaps(
                $connection,
                $type,
                $department_id,
                $normalized['date'] . ' ' . $normalized['start'],
                $normalized['date'] . ' ' . $normalized['end'],
                (int) $slot_id
            ) ) {
                throw new InvalidArgumentException( 'Slot bertumpang tindih dengan jadwal lain.' );
            }
            $update = $connection->prepare(
                'UPDATE HRS_SLOT_WAWANCARA
                 SET START_AT = TO_TIMESTAMP(:start_at, \'YYYY-MM-DD HH24:MI:SS\'),
                     ENDS_AT = TO_TIMESTAMP(:end_at, \'YYYY-MM-DD HH24:MI:SS\'),
                     ZONA_WAKTU = :timezone, METODE_WAWANCARA = :method, LOKASI = :location,
                     KAPASITAS = :capacity, NAMA_PEWAWANCARA = :interviewer, MEETING_URL = :meeting_url
                 WHERE SLOT_WAWANCARA_ID = :slot_id'
            );
            $update->execute(
                [
                    'start_at' => $normalized['date'] . ' ' . $normalized['start'],
                    'end_at' => $normalized['date'] . ' ' . $normalized['end'],
                    'timezone' => wp_timezone_string(),
                    'method' => $normalized['method'],
                    'location' => $normalized['location'],
                    'capacity' => $normalized['capacity'],
                    'interviewer' => $normalized['interviewer'],
                    'meeting_url' => $normalized['meeting_url'],
                    'slot_id' => (int) $slot_id,
                ]
            );
            $connection->commit();
            return [ 'success' => true ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => $exception->getMessage() ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_error( 'Interview schedule update failed', $exception );
            return [ 'success' => false, 'error' => 'Jadwal wawancara gagal diperbarui ke Oracle.' ];
        }
    }

    /** @return array{success: bool, error?: string} */
    public function delete_interview_slot( string $slot_id, string $type, ?int $department_id ): array {
        if ( ! ctype_digit( $slot_id ) || '0' === $slot_id
            || ! in_array( $type, [ 'INTERVIEW_HR', 'INTERVIEW_USER' ], true )
            || ( 'INTERVIEW_USER' === $type && ( ! $department_id || $department_id < 1 ) ) ) {
            return [ 'success' => false, 'error' => 'Slot wawancara tidak valid.' ];
        }
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $lock = $connection->prepare(
                'SELECT SLOT_WAWANCARA_ID FROM HRS_SLOT_WAWANCARA
                 WHERE SLOT_WAWANCARA_ID = :slot_id AND JENIS_WAWANCARA = :type
                   AND ((:is_hr = 1 AND DEPARTEMEN_ID IS NULL) OR DEPARTEMEN_ID = :department_id)
                 FOR UPDATE'
            );
            $lock->execute(
                [
                    'slot_id' => (int) $slot_id,
                    'type' => $type,
                    'is_hr' => 'INTERVIEW_HR' === $type ? 1 : 0,
                    'department_id' => $department_id,
                ]
            );
            if ( false === $lock->fetchColumn() ) {
                throw new InvalidArgumentException( 'Slot wawancara tidak ditemukan.' );
            }
            if ( $this->interview_slot_booking_count( $connection, (int) $slot_id ) > 0 ) {
                throw new InvalidArgumentException( 'Slot yang sudah dipesan tidak dapat dihapus.' );
            }
            $delete = $connection->prepare( 'DELETE FROM HRS_SLOT_WAWANCARA WHERE SLOT_WAWANCARA_ID = :slot_id' );
            $delete->execute( [ 'slot_id' => (int) $slot_id ] );
            $connection->commit();
            return [ 'success' => true ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => $exception->getMessage() ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_error( 'Interview schedule deletion failed', $exception );
            return [ 'success' => false, 'error' => 'Jadwal wawancara gagal dihapus dari Oracle.' ];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_applicant_interview_applications( string $applicant_id ): array {
        if ( ! ctype_digit( $applicant_id ) || '0' === $applicant_id ) {
            return [];
        }
        $this->last_error = null;
        return $this->fetch_all(
            'SELECT l.LAMARAN_ID AS "application_id",
                    l.STATUS_TERKINI AS "stage",
                    l.STATUS_AKHIR AS "final_status",
                    NVL(d.JUDUL_PEKERJAAN, k.JUDUL_PEKERJAAN) AS "position",
                    NVL(d.NAMA_DEPARTEMENT, k.NAMA_DEPARTEMEN) AS "department",
                    CASE UPPER(TRIM(l.STATUS_TERKINI))
                        WHEN \'INTERVIEW_HR\' THEN \'INTERVIEW_HR\'
                        WHEN \'INTERVIEW_USER\' THEN \'INTERVIEW_USER\'
                    END AS "interview_type"
             FROM HRS_LAMARAN l
             JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.DETAIL_LOWONGAN_ID = l.DETAIL_LOWONGAN_ID
             LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.KOLOM_PENDAFTARAN_ID = d.KOLOM_PENDAFTARAN_ID
             WHERE l.PROFILE_KANDIDAT_ID = :active_applicant_id
               AND UPPER(TRIM(l.STATUS_TERKINI)) IN (\'INTERVIEW_HR\', \'INTERVIEW_USER\')
               AND UPPER(TRIM(NVL(l.STATUS_AKHIR, \'IN_PROGRESS\'))) NOT IN
                    (\'DITERIMA\', \'ACCEPTED\', \'DITOLAK\', \'REJECTED\')
             UNION
             SELECT l.LAMARAN_ID AS "application_id",
                    l.STATUS_TERKINI AS "stage",
                    l.STATUS_AKHIR AS "final_status",
                    NVL(d.JUDUL_PEKERJAAN, k.JUDUL_PEKERJAAN) AS "position",
                    NVL(d.NAMA_DEPARTEMENT, k.NAMA_DEPARTEMEN) AS "department",
                    b.JENIS_WAWANCARA AS "interview_type"
             FROM HRS_LAMARAN l
             JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.DETAIL_LOWONGAN_ID = l.DETAIL_LOWONGAN_ID
             LEFT JOIN HRS_KOLOM_LANDING_PENDAFTARAN k ON k.KOLOM_PENDAFTARAN_ID = d.KOLOM_PENDAFTARAN_ID
             JOIN HRS_BOOKING_INTERVIEW b ON b.LAMARAN_ID = l.LAMARAN_ID
             WHERE l.PROFILE_KANDIDAT_ID = :booked_applicant_id
               AND UPPER(TRIM(b.STATUS_PEMESANAN)) = \'CONFIRMED\'
             ORDER BY "application_id" DESC',
            [
                'active_applicant_id' => (int) $applicant_id,
                'booked_applicant_id' => (int) $applicant_id,
            ]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     * @deprecated Renamed to avoid duplicate method name. Was using legacy HRS_SLOT_WAWANCARA schema.
     */
    public function get_applicant_interview_slots_legacy( string $applicant_id, string $application_id, string $type ): array {
        if ( ! ctype_digit( $applicant_id ) || ! ctype_digit( $application_id ) || '0' === $applicant_id || '0' === $application_id || ! in_array( $type, [ 'INTERVIEW_HR', 'INTERVIEW_USER' ], true ) ) {
            return [];
        }
        $applications = $this->fetch_all(
            'SELECT l.STATUS_TERKINI AS "stage", d.DEPARTEMENT_ID AS "department_id"
             FROM HRS_LAMARAN l
             JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.DETAIL_LOWONGAN_ID = l.DETAIL_LOWONGAN_ID
             WHERE l.LAMARAN_ID = :application_id AND l.PROFILE_KANDIDAT_ID = :applicant_id',
            [ 'application_id' => (int) $application_id, 'applicant_id' => (int) $applicant_id ]
        );
        $application = $applications[0] ?? null;
        if ( ! $application || strtoupper( trim( (string) $application['stage'] ) ) !== $type ) {
            return [];
        }
        $department_id = (int) $application['department_id'];
        if ( 'INTERVIEW_USER' === $type ) {
            $assignments = $this->fetch_all(
                'SELECT account.departemen_id AS "department_id"
                 FROM HRS_HASIL_WAWANCARA_HR hr
                 JOIN HRS_ROLE_AKSES account ON account.role_akses_id = hr.role_akses_id
                 WHERE hr.lamaran_id = :application_id
                   AND hr.status_hasil = \'LOLOS\'
                   AND account.peran = \'KEPALA_DEPARTEMEN\'
                   AND UPPER(TRIM(account.status_akun)) = \'ACTIVE\'',
                [ 'application_id' => (int) $application_id ]
            );
            $department_id = (int) ( $assignments[0]['department_id'] ?? 0 );
            if ( $this->has_error() || $department_id < 1 ) {
                return [];
            }
        }

        $this->last_error = null;
        return $this->fetch_all(
            'SELECT s.SLOT_WAWANCARA_ID AS "slot_id",
                    TO_CHAR(s.START_AT, \'YYYY-MM-DD\') AS "slot_date",
                    TO_CHAR(s.START_AT, \'HH24:MI\') AS "start_time",
                    TO_CHAR(s.ENDS_AT, \'HH24:MI\') AS "end_time",
                    s.ZONA_WAKTU AS "timezone",
                    s.METODE_WAWANCARA AS "method",
                    s.LOKASI AS "location",
                    s.MEETING_URL AS "meeting_url",
                    s.KAPASITAS AS "capacity",
                    s.NAMA_PEWAWANCARA AS "interviewer",
                    COUNT(CASE WHEN UPPER(TRIM(b.STATUS_PEMESANAN)) = \'CONFIRMED\' THEN 1 END) AS "booked"
             FROM HRS_SLOT_WAWANCARA s
             LEFT JOIN HRS_BOOKING_INTERVIEW b ON b.SLOT_WAWANCARA_ID = s.SLOT_WAWANCARA_ID
             WHERE s.JENIS_WAWANCARA = :type
               AND ((:is_hr = 1 AND s.DEPARTEMEN_ID IS NULL) OR s.DEPARTEMEN_ID = :department_id)
               AND FROM_TZ(s.START_AT, s.ZONA_WAKTU) > SYSTIMESTAMP
             GROUP BY s.SLOT_WAWANCARA_ID, s.START_AT, s.ENDS_AT, s.ZONA_WAKTU,
                      s.METODE_WAWANCARA, s.LOKASI, s.MEETING_URL, s.KAPASITAS, s.NAMA_PEWAWANCARA
             HAVING COUNT(CASE WHEN UPPER(TRIM(b.STATUS_PEMESANAN)) = \'CONFIRMED\' THEN 1 END) < s.KAPASITAS
             ORDER BY s.START_AT, s.SLOT_WAWANCARA_ID',
            [
                'type' => $type,
                'is_hr' => 'INTERVIEW_HR' === $type ? 1 : 0,
                'department_id' => 'INTERVIEW_USER' === $type ? $department_id : 0,
            ]
        );
    }

    /**
     * @return array<string, mixed>|null
     * @deprecated Renamed to avoid duplicate method name. Was using legacy HRS_BOOKING_INTERVIEW schema.
     */
    public function get_applicant_interview_booking_legacy( string $applicant_id, string $application_id, string $type ): ?array {
        if ( ! ctype_digit( $applicant_id ) || ! ctype_digit( $application_id ) || ! in_array( $type, [ 'INTERVIEW_HR', 'INTERVIEW_USER' ], true ) ) {
            return null;
        }
        $this->last_error = null;
        $rows = $this->fetch_all(
            'SELECT b.BOOKING_INTERVIEW_ID AS "booking_id",
                    s.SLOT_WAWANCARA_ID AS "slot_id",
                    TO_CHAR(s.START_AT, \'YYYY-MM-DD\') AS "slot_date",
                    TO_CHAR(s.START_AT, \'HH24:MI\') AS "start_time",
                    TO_CHAR(s.ENDS_AT, \'HH24:MI\') AS "end_time",
                    s.ZONA_WAKTU AS "timezone",
                    s.METODE_WAWANCARA AS "method",
                    s.LOKASI AS "location",
                    s.MEETING_URL AS "meeting_url",
                    s.NAMA_PEWAWANCARA AS "interviewer"
             FROM HRS_BOOKING_INTERVIEW b
             JOIN HRS_SLOT_WAWANCARA s ON s.SLOT_WAWANCARA_ID = b.SLOT_WAWANCARA_ID
             JOIN HRS_LAMARAN l ON l.LAMARAN_ID = b.LAMARAN_ID
             WHERE l.PROFILE_KANDIDAT_ID = :applicant_id
               AND b.LAMARAN_ID = :application_id
               AND b.JENIS_WAWANCARA = :type
               AND UPPER(TRIM(b.STATUS_PEMESANAN)) = \'CONFIRMED\'',
            [
                'applicant_id' => (int) $applicant_id,
                'application_id' => (int) $application_id,
                'type' => $type,
            ]
        );
        return $rows[0] ?? null;
    }

    /** @return array{success: bool, error?: string} */
    public function book_application_interview( string $applicant_id, string $application_id, string $slot_id, string $type ): array {
        foreach ( [ $applicant_id, $application_id, $slot_id ] as $identifier ) {
            if ( ! ctype_digit( $identifier ) || '0' === $identifier ) {
                return [ 'success' => false, 'error' => 'Data lamaran atau jadwal tidak valid.' ];
            }
        }
        if ( ! in_array( $type, [ 'INTERVIEW_HR', 'INTERVIEW_USER' ], true ) ) {
            return [ 'success' => false, 'error' => 'Tahap wawancara tidak valid.' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();
            $application_query = $connection->prepare(
                'SELECT l.STATUS_TERKINI, l.STATUS_AKHIR, d.DEPARTEMENT_ID
                 FROM HRS_LAMARAN l
                 JOIN HRS_DETAIL_INFO_LOWONGAN d ON d.DETAIL_LOWONGAN_ID = l.DETAIL_LOWONGAN_ID
                 WHERE l.LAMARAN_ID = :application_id AND l.PROFILE_KANDIDAT_ID = :applicant_id
                 FOR UPDATE OF l.LAMARAN_ID'
            );
            $application_query->execute(
                [ 'application_id' => (int) $application_id, 'applicant_id' => (int) $applicant_id ]
            );
            $application = $application_query->fetch( PDO::FETCH_ASSOC );
            if ( ! $application || strtoupper( trim( (string) $application['STATUS_TERKINI'] ) ) !== $type
                || in_array( strtoupper( trim( (string) $application['STATUS_AKHIR'] ) ), [ 'DITERIMA', 'ACCEPTED', 'DITOLAK', 'REJECTED' ], true ) ) {
                throw new InvalidArgumentException( 'Lamaran belum berada pada tahap wawancara ini atau sudah selesai.' );
            }
            $department_id = (int) $application['DEPARTEMENT_ID'];
            if ( 'INTERVIEW_USER' === $type ) {
                $assigned_department_query = $connection->prepare(
                    'SELECT account.departemen_id
                     FROM HRS_HASIL_WAWANCARA_HR hr
                     JOIN HRS_ROLE_AKSES account ON account.role_akses_id = hr.role_akses_id
                     WHERE hr.lamaran_id = :application_id
                       AND hr.status_hasil = \'LOLOS\'
                       AND account.peran = \'KEPALA_DEPARTEMEN\'
                       AND UPPER(TRIM(account.status_akun)) = \'ACTIVE\''
                );
                $assigned_department_query->execute( [ 'application_id' => (int) $application_id ] );
                $assigned_department_id = $assigned_department_query->fetchColumn();
                if ( false === $assigned_department_id || (int) $assigned_department_id < 1 ) {
                    throw new InvalidArgumentException( 'Lamaran ini belum memiliki penempatan wawancara User Department yang aktif.' );
                }
                $department_id = (int) $assigned_department_id;
            }

            $existing = $connection->prepare(
                'SELECT COUNT(*) FROM HRS_BOOKING_INTERVIEW WHERE LAMARAN_ID = :application_id AND JENIS_WAWANCARA = :type'
            );
            $existing->execute( [ 'application_id' => (int) $application_id, 'type' => $type ] );
            if ( 0 < (int) $existing->fetchColumn() ) {
                throw new InvalidArgumentException( 'Lamaran ini sudah memiliki jadwal. Hubungi HR bila perlu bantuan.' );
            }

            $slot_query = $connection->prepare(
                'SELECT SLOT_WAWANCARA_ID, KAPASITAS,
                        CASE WHEN FROM_TZ(START_AT, ZONA_WAKTU) > SYSTIMESTAMP THEN 1 ELSE 0 END AS IS_FUTURE
                 FROM HRS_SLOT_WAWANCARA
                 WHERE SLOT_WAWANCARA_ID = :slot_id
                   AND JENIS_WAWANCARA = :type
                   AND ((:is_hr = 1 AND DEPARTEMEN_ID IS NULL) OR DEPARTEMEN_ID = :department_id)
                 FOR UPDATE'
            );
            $slot_query->execute(
                [
                    'slot_id' => (int) $slot_id,
                    'type' => $type,
                    'is_hr' => 'INTERVIEW_HR' === $type ? 1 : 0,
                    'department_id' => 'INTERVIEW_USER' === $type ? $department_id : 0,
                ]
            );
            $slot = $slot_query->fetch( PDO::FETCH_ASSOC );
            if ( ! $slot || 1 !== (int) $slot['IS_FUTURE'] ) {
                throw new InvalidArgumentException( 'Jadwal tidak tersedia atau sudah lewat.' );
            }

            $booking_count = $connection->prepare(
                'SELECT COUNT(*) FROM HRS_BOOKING_INTERVIEW
                 WHERE SLOT_WAWANCARA_ID = :slot_id AND UPPER(TRIM(STATUS_PEMESANAN)) = :status'
            );
            $booking_count->execute( [ 'slot_id' => (int) $slot_id, 'status' => 'CONFIRMED' ] );
            if ( (int) $booking_count->fetchColumn() >= (int) $slot['KAPASITAS'] ) {
                throw new InvalidArgumentException( 'Jadwal baru saja penuh. Silakan pilih slot lain.' );
            }

            $insert = $connection->prepare(
                'INSERT INTO HRS_BOOKING_INTERVIEW
                    (LAMARAN_ID, JENIS_WAWANCARA, SLOT_WAWANCARA_ID, STATUS_PEMESANAN, WAKTU_PEMESANAN)
                 VALUES (:application_id, :type, :slot_id, :status, CURRENT_TIMESTAMP)'
            );
            $insert->execute(
                [
                    'application_id' => (int) $application_id,
                    'type' => $type,
                    'slot_id' => (int) $slot_id,
                    'status' => 'CONFIRMED',
                ]
            );
            $connection->commit();
            return [ 'success' => true ];
        } catch ( InvalidArgumentException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            return [ 'success' => false, 'error' => $exception->getMessage() ];
        } catch ( PDOException | RuntimeException $exception ) {
            if ( $connection instanceof PDO && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_error( 'Interview booking failed', $exception );
            return [ 'success' => false, 'error' => 'Booking wawancara gagal disimpan. Silakan coba kembali.' ];
        }
    }

    /**
     * @param array<string, mixed> $slot
     * @return array{date: string, start: string, end: string, method: string, location: string, meeting_url: string, interviewer: string, capacity: int}|null
     */
    private function normalize_interview_slot( string $date, array $slot, DateTimeZone $timezone, DateTimeImmutable $now ): ?array {
        $start = trim( (string) ( $slot['start'] ?? '' ) );
        $end = trim( (string) ( $slot['end'] ?? '' ) );
        $start_at = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $start, $timezone );
        $end_at = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $end, $timezone );
        $capacity = filter_var( $slot['capacity'] ?? null, FILTER_VALIDATE_INT );
        $mode = strtoupper( trim( (string) ( $slot['mode'] ?? '' ) ) );
        if ( ! $start_at || ! $end_at || $start_at->format( 'Y-m-d H:i' ) !== $date . ' ' . $start
            || $end_at->format( 'Y-m-d H:i' ) !== $date . ' ' . $end || $end_at <= $start_at
            || $start_at <= $now || false === $capacity || $capacity < 1 || $capacity > 100
            || ! in_array( $mode, [ 'ONLINE', 'OFFLINE' ], true ) ) {
            return null;
        }

        $location = trim( sanitize_text_field( (string) ( 'ONLINE' === $mode ? ( $slot['platform'] ?? '' ) : ( $slot['location'] ?? '' ) ) ) );
        $meeting_url = 'ONLINE' === $mode ? esc_url_raw( trim( (string) ( $slot['meeting_url'] ?? '' ) ), [ 'http', 'https' ] ) : '';
        $interviewer = trim( sanitize_text_field( (string) ( $slot['interviewer'] ?? '' ) ) );
        if ( '' === $location || 255 < strlen( $location ) || 255 < strlen( $interviewer )
            || ( 'ONLINE' === $mode && ( '' === $meeting_url || ! wp_http_validate_url( $meeting_url ) ) ) ) {
            return null;
        }

        return [
            'date' => $date,
            'start' => $start_at->format( 'H:i:00' ),
            'end' => $end_at->format( 'H:i:00' ),
            'method' => $mode,
            'location' => $location,
            'meeting_url' => $meeting_url,
            'interviewer' => $interviewer,
            'capacity' => (int) $capacity,
        ];
    }

    private function interview_slot_overlaps( PDO $connection, string $type, ?int $department_id, string $start, string $end, int $exclude_slot_id ): bool {
        $query = $connection->prepare(
            'SELECT COUNT(*) FROM HRS_SLOT_WAWANCARA
             WHERE JENIS_WAWANCARA = :type AND
                   ((:is_hr = 1 AND DEPARTEMEN_ID IS NULL) OR DEPARTEMEN_ID = :department_id)
               AND START_AT < TO_TIMESTAMP(:end_at, \'YYYY-MM-DD HH24:MI:SS\')
               AND ENDS_AT > TO_TIMESTAMP(:start_at, \'YYYY-MM-DD HH24:MI:SS\')
               AND SLOT_WAWANCARA_ID <> :exclude_slot_id'
        );
        $query->execute(
            [
                'type' => $type,
                'is_hr' => 'INTERVIEW_HR' === $type ? 1 : 0,
                'department_id' => $department_id,
                'end_at' => $end,
                'start_at' => $start,
                'exclude_slot_id' => $exclude_slot_id,
            ]
        );
        return 0 < (int) $query->fetchColumn();
    }

    private function interview_slot_booking_count( PDO $connection, int $slot_id ): int {
        $query = $connection->prepare(
            'SELECT COUNT(*) FROM HRS_BOOKING_INTERVIEW
             WHERE SLOT_WAWANCARA_ID = :slot_id AND UPPER(TRIM(STATUS_PEMESANAN)) = :status'
        );
        $query->execute( [ 'slot_id' => $slot_id, 'status' => 'CONFIRMED' ] );
        return (int) $query->fetchColumn();
    }

    /** @return array<int, array{date: string, status: string, slots: array<int, array<string, string>>}>
     */
    public function get_interview_availability( string $token = '' ): array {
        $rows = $this->fetch_all(
            'SELECT interview_date AS slot_date, start_time, end_time, status FROM daw_interview_slots WHERE status IN (:available, :full) AND interview_date >= CURRENT_DATE ORDER BY interview_date, start_time',
            [ 'available' => 'available', 'full' => 'full' ]
        );
        $days = [];
        foreach ( $rows as $row ) {
            $date = (string) ( $row['slot_date'] ?? '' );
            if ( '' === $date ) {
                continue;
            }
            $days[ $date ]['date'] = $date;
            $days[ $date ]['status'] = 'full';
            $slot_status = strtolower( (string) ( $row['status'] ?? 'full' ) );
            $days[ $date ]['slots'][] = [ 'start' => (string) $row['start_time'], 'end' => (string) $row['end_time'], 'status' => $slot_status ];
            if ( 'available' === $slot_status ) {
                $days[ $date ]['status'] = 'available';
            }
        }
        return array_values( $days );
    }

    public function has_error(): bool {
        return null !== $this->last_error;
    }

    public function is_interview_evaluation_schema_available(): bool {
        return $this->has_interview_evaluation_columns();
    }

    public function is_hr_user_interview_routing_schema_available(): bool {
        return $this->has_hr_user_interview_route_columns() && $this->has_user_interview_actor_column();
    }

    public function is_hr_interview_draft_schema_available(): bool {
        return $this->has_hr_interview_draft_table();
    }

    public function is_application_interview_link_available(): ?bool {
        if ( null === $this->user_interview_application_link_exists ) {
            $this->has_user_interview_application_link();
        }

        return $this->user_interview_application_link_exists;
    }

    /**
     * @return array<string, bool>|null
     */
    private function get_proctoring_report_columns(): ?array {
        if ( null !== $this->proctoring_report_columns ) {
            return $this->proctoring_report_columns;
        }

        $columns = [
            'application_id' => false,
            'assessment_stage' => false,
            'client_ip' => false,
            'client_user_agent' => false,
            'detection_duration_ms' => false,
            'detection_confidence' => false,
            'severity' => false,
            'repeat_count' => false,
            'warning_level' => false,
            'warning_at' => false,
            'review_status' => false,
            'reviewed_by' => false,
            'reviewed_at' => false,
            'review_note' => false,
        ];
        $event_column_keys = [
            'ASSESSMENT_STAGE' => 'assessment_stage',
            'CLIENT_IP' => 'client_ip',
            'CLIENT_USER_AGENT' => 'client_user_agent',
            'DETECTION_DURATION_MS' => 'detection_duration_ms',
            'DETECTION_CONFIDENCE' => 'detection_confidence',
            'SEVERITY' => 'severity',
            'REPEAT_COUNT' => 'repeat_count',
            'WARNING_LEVEL' => 'warning_level',
            'WARNING_AT' => 'warning_at',
            'REVIEW_STATUS' => 'review_status',
            'REVIEWED_BY' => 'reviewed_by',
            'REVIEWED_AT' => 'reviewed_at',
            'REVIEW_NOTE' => 'review_note',
        ];
        try {
            $statement = $this->get_connection()->prepare(
                'SELECT TABLE_NAME, COLUMN_NAME FROM USER_TAB_COLUMNS
                 WHERE (TABLE_NAME = :session_table AND COLUMN_NAME = :application_column)
                    OR (TABLE_NAME = :event_table AND COLUMN_NAME IN (
                        :stage_column, :ip_column, :user_agent_column, :duration_column, :confidence_column,
                        :severity_column, :repeat_column, :warning_level_column, :warning_at_column,
                        :review_status_column, :reviewed_by_column, :reviewed_at_column, :review_note_column
                    ))'
            );
            $statement->execute(
                [
                    'session_table' => 'HRS_PSY_PROCTOR_SESSIONS',
                    'application_column' => 'APPLICATION_ID',
                    'event_table' => 'HRS_PSY_PROCTOR_EVENTS',
                    'stage_column' => 'ASSESSMENT_STAGE',
                    'ip_column' => 'CLIENT_IP',
                    'user_agent_column' => 'CLIENT_USER_AGENT',
                    'duration_column' => 'DETECTION_DURATION_MS',
                    'confidence_column' => 'DETECTION_CONFIDENCE',
                    'severity_column' => 'SEVERITY',
                    'repeat_column' => 'REPEAT_COUNT',
                    'warning_level_column' => 'WARNING_LEVEL',
                    'warning_at_column' => 'WARNING_AT',
                    'review_status_column' => 'REVIEW_STATUS',
                    'reviewed_by_column' => 'REVIEWED_BY',
                    'reviewed_at_column' => 'REVIEWED_AT',
                    'review_note_column' => 'REVIEW_NOTE',
                ]
            );
            while ( false !== ( $column = $statement->fetch( PDO::FETCH_ASSOC ) ) ) {
                if ( 'HRS_PSY_PROCTOR_SESSIONS' === $column['TABLE_NAME'] ) {
                    $columns['application_id'] = true;
                } elseif ( isset( $event_column_keys[ $column['COLUMN_NAME'] ] ) ) {
                    $columns[ $event_column_keys[ $column['COLUMN_NAME'] ] ] = true;
                }
            }
            $this->proctoring_report_columns = $columns;
            if ( ! $columns['application_id'] || ! $columns['assessment_stage']
                || ! $columns['client_ip'] || ! $columns['client_user_agent']
                || ! $columns['review_status'] || ! $columns['detection_duration_ms'] ) {
                error_log( 'Recruitment Oracle schema warning: Psychotest report migrations 021/022/023 are incomplete; unavailable session links, event metadata, or review state will be omitted from reports.' );
            }

            return $columns;
        } catch ( PDOException | RuntimeException $exception ) {
            $this->last_error = $exception->getMessage();
            $this->log_error( 'Psychotest report schema lookup failed', $exception );
            return null;
        }
    }

    private function get_application_token_column_expression(): ?string {
        if ( null === $this->application_token_column_exists ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COUNT(*) FROM USER_TAB_COLUMNS WHERE TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
                );
                $statement->execute( [ 'table_name' => 'HRS_LAMARAN', 'column_name' => 'APPLICATION_TOKEN' ] );
                $this->application_token_column_exists = 0 < (int) $statement->fetchColumn();
            } catch ( PDOException | RuntimeException $exception ) {
                $this->last_error = $exception->getMessage();
                $this->log_error( 'Application token schema lookup failed', $exception );
                return null;
            }
        }

        return $this->application_token_column_exists ? 'l.application_token' : 'CAST(NULL AS VARCHAR2(64))';
    }

    private function has_user_interview_application_link(): bool {
        if ( null === $this->user_interview_application_link_exists ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COUNT(*) FROM USER_TAB_COLUMNS WHERE TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
                );
                $statement->execute( [ 'table_name' => 'HRS_HASIL_WAWANCARA_USER', 'column_name' => 'LAMARAN_ID' ] );
                $this->user_interview_application_link_exists = 0 < (int) $statement->fetchColumn();
                if ( ! $this->user_interview_application_link_exists ) {
                    error_log( 'Recruitment Oracle schema warning: User interview results are omitted because HRS_HASIL_WAWANCARA_USER.LAMARAN_ID is unavailable.' );
                }
            } catch ( PDOException | RuntimeException $exception ) {
                $this->log_error( 'User interview application-link schema lookup failed', $exception );
                return false;
            }
        }

        return $this->user_interview_application_link_exists;
    }

    private function has_interview_evaluation_columns(): bool {
        if ( null === $this->interview_evaluation_columns_exist ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COUNT(*)
                     FROM USER_TAB_COLUMNS
                     WHERE (TABLE_NAME = \'HRS_HASIL_WAWANCARA_HR\' AND COLUMN_NAME IN (\'PENILAIAN_ASPEK_JSON\', \'CHECKLIST_PSIKOTES_JSON\'))
                        OR (TABLE_NAME = \'HRS_RIWAYAT_WAWANCARA_HR\' AND COLUMN_NAME IN (\'PENILAIAN_ASPEK_JSON\', \'CHECKLIST_PSIKOTES_JSON\'))
                        OR (TABLE_NAME = \'HRS_HASIL_WAWANCARA_USER\' AND COLUMN_NAME = \'PENILAIAN_ASPEK_JSON\')'
                );
                $statement->execute();
                $this->interview_evaluation_columns_exist = 5 === (int) $statement->fetchColumn();
            } catch ( PDOException | RuntimeException $exception ) {
                $this->log_error( 'Interview evaluation schema lookup failed', $exception );
                return false;
            }
        }

        return $this->interview_evaluation_columns_exist;
    }

    private function has_hr_user_interview_route_columns(): bool {
        if ( null === $this->hr_user_interview_route_columns_exist ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COUNT(*)
                     FROM USER_TAB_COLUMNS
                     WHERE TABLE_NAME = \'HRS_HASIL_WAWANCARA_HR\'
                       AND COLUMN_NAME IN (\'TARGET_DEPARTMENT_ID\', \'USER_INTERVIEW_MODE\')'
                );
                $statement->execute();
                $this->hr_user_interview_route_columns_exist = 2 === (int) $statement->fetchColumn();
            } catch ( PDOException | RuntimeException $exception ) {
                $this->log_error( 'HR User interview routing schema lookup failed', $exception );
                return false;
            }
        }

        return $this->hr_user_interview_route_columns_exist;
    }

    private function has_user_interview_actor_column(): bool {
        if ( null === $this->user_interview_actor_column_exists ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COUNT(*) FROM USER_TAB_COLUMNS
                     WHERE TABLE_NAME = \'HRS_HASIL_WAWANCARA_USER\'
                       AND COLUMN_NAME = \'PEWAWANCARA_ROLE_AKSES_ID\''
                );
                $statement->execute();
                $this->user_interview_actor_column_exists = 0 < (int) $statement->fetchColumn();
            } catch ( PDOException | RuntimeException $exception ) {
                $this->log_error( 'User interview actor schema lookup failed', $exception );
                return false;
            }
        }

        return $this->user_interview_actor_column_exists;
    }

    private function has_hr_interview_draft_table(): bool {
        if ( null === $this->hr_interview_draft_table_exists ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COUNT(*)
                     FROM USER_TABLES
                     WHERE TABLE_NAME = :table_name'
                );
                $statement->execute( [ 'table_name' => 'HRS_DRAFT_WAWANCARA_HR' ] );
                $this->hr_interview_draft_table_exists = 0 < (int) $statement->fetchColumn();
            } catch ( PDOException | RuntimeException $exception ) {
                $this->log_error( 'HR interview draft schema lookup failed', $exception );
                return false;
            }
        }

        return $this->hr_interview_draft_table_exists;
    }

    public function user_interview_round_history_available(): bool {
        if ( null === $this->user_interview_round_history_table_exists ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COUNT(*) FROM USER_TABLES WHERE TABLE_NAME = :table_name'
                );
                $statement->execute( [ 'table_name' => 'HRS_RIWAYAT_WAWANCARA_USER' ] );
                $this->user_interview_round_history_table_exists = 0 < (int) $statement->fetchColumn();
            } catch ( PDOException | RuntimeException $exception ) {
                $this->last_error = $exception->getMessage();
                $this->log_error( 'User interview round history schema lookup failed', $exception );
                return false;
            }
        }

        return $this->user_interview_round_history_table_exists;
    }

    private function has_interview_schedule_table(): bool {
        if ( null === $this->interview_schedule_table_exists ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COUNT(*) FROM USER_TABLES WHERE TABLE_NAME = :table_name'
                );
                $statement->execute( [ 'table_name' => 'HRS_INTERVIEW_SCHEDULE' ] );
                $this->interview_schedule_table_exists = 0 < (int) $statement->fetchColumn();
                if ( ! $this->interview_schedule_table_exists ) {
                    $this->last_error = 'HRS_INTERVIEW_SCHEDULE is unavailable; apply migration 018 before using interview schedules.';
                    error_log( 'Recruitment Oracle schema warning: HRS_INTERVIEW_SCHEDULE is unavailable; interview schedule reads and writes are disabled.' );
                }
            } catch ( PDOException | RuntimeException $exception ) {
                $this->log_error( 'Interview schedule schema lookup failed', $exception );
                return false;
            }
        }
        if ( ! $this->interview_schedule_table_exists ) {
            $this->last_error = 'HRS_INTERVIEW_SCHEDULE is unavailable; apply migration 018 before using interview schedules.';
        }

        return $this->interview_schedule_table_exists;
    }

    private function has_interview_schedule_interviewer_column(): bool {
        if ( null === $this->interview_schedule_interviewer_column_exists ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COUNT(*) FROM USER_TAB_COLUMNS WHERE TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
                );
                $statement->execute( [ 'table_name' => 'HRS_INTERVIEW_SCHEDULE', 'column_name' => 'INTERVIEWER_NAME' ] );
                $this->interview_schedule_interviewer_column_exists = 0 < (int) $statement->fetchColumn();
                if ( ! $this->interview_schedule_interviewer_column_exists ) {
                    error_log( 'Recruitment Oracle schema warning: HRS_INTERVIEW_SCHEDULE.INTERVIEWER_NAME is unavailable; schedule reads will omit interviewer names and writes will be rejected until migration 020 is applied.' );
                }
            } catch ( PDOException | RuntimeException $exception ) {
                $this->log_error( 'Interview schedule interviewer schema lookup failed', $exception );
                return false;
            }
        }
        return $this->interview_schedule_interviewer_column_exists;
    }

    private function has_interview_booking_table(): bool {
        if ( null === $this->interview_booking_table_exists ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COUNT(*) FROM USER_TABLES WHERE TABLE_NAME = :table_name'
                );
                $statement->execute( [ 'table_name' => 'HRS_INTERVIEW_BOOKING' ] );
                $this->interview_booking_table_exists = 0 < (int) $statement->fetchColumn();
            } catch ( PDOException | RuntimeException $exception ) {
                $this->interview_booking_table_exists = false;
                $this->log_error( 'Interview booking schema lookup failed', $exception );
            }
        }

        return $this->interview_booking_table_exists;
    }

    private function has_psychotest_candidate_score_columns(): bool {
        if ( null === $this->psychotest_candidate_score_columns_exist ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COUNT(*) FROM USER_TAB_COLUMNS WHERE TABLE_NAME = :table_name AND COLUMN_NAME IN (:candidate_column, :score_column, :date_column, :application_column)'
                );
                $statement->execute(
                    [
                        'table_name' => 'HRS_HASIL_TES_PSIKOLOGI',
                        'candidate_column' => 'KANDIDAT_ID',
                        'score_column' => 'NILAI',
                        'date_column' => 'DIKUMPULKAN_PADA',
                        'application_column' => 'LAMARAN_ID',
                    ]
                );
                $this->psychotest_candidate_score_columns_exist = 4 === (int) $statement->fetchColumn();
                if ( ! $this->psychotest_candidate_score_columns_exist ) {
                    error_log( 'Recruitment Oracle schema warning: Application-specific psychotest scores are omitted because HRS_HASIL_TES_PSIKOLOGI.LAMARAN_ID is unavailable; review and apply migration 019.' );
                }
            } catch ( PDOException | RuntimeException $exception ) {
                $this->psychotest_candidate_score_columns_exist = false;
                $this->log_error( 'Psychotest score schema lookup failed', $exception );
            }
        }

        return $this->psychotest_candidate_score_columns_exist;
    }

    private function application_has_completed_psychotest( PDO $connection, string $application_id ): bool {
        $statement = $connection->prepare(
            'SELECT COUNT(*) FROM HRS_HASIL_TES_PSIKOLOGI WHERE LAMARAN_ID = :application_id AND DIKUMPULKAN_PADA IS NOT NULL'
        );
        $statement->execute( [ 'application_id' => $application_id ] );
        return 0 < (int) $statement->fetchColumn();
    }

    private function get_detail_vacancy_department_id_column(): string {
        if ( null === $this->detail_vacancy_department_id_column ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COLUMN_NAME FROM USER_TAB_COLUMNS WHERE TABLE_NAME = :table_name AND COLUMN_NAME IN (\'DEPARTEMENT_ID\', \'DEPARTEMEN_ID\')'
                );
                $statement->execute( [ 'table_name' => 'HRS_DETAIL_INFO_LOWONGAN' ] );
                $cols = $statement->fetchAll( PDO::FETCH_COLUMN );
                if ( in_array( 'DEPARTEMENT_ID', $cols, true ) ) {
                    $this->detail_vacancy_department_id_column = 'd.departement_id';
                } elseif ( in_array( 'DEPARTEMEN_ID', $cols, true ) ) {
                    $this->detail_vacancy_department_id_column = 'd.departemen_id';
                } else {
                    $this->detail_vacancy_department_id_column = 'CAST(NULL AS NUMBER)';
                }
            } catch ( Throwable $exception ) {
                $this->detail_vacancy_department_id_column = 'd.departement_id';
            }
        }

        return $this->detail_vacancy_department_id_column;
    }

    private function get_detail_vacancy_department_name_column(): string {
        if ( null === $this->detail_vacancy_department_name_column ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COLUMN_NAME FROM USER_TAB_COLUMNS WHERE TABLE_NAME = :table_name AND COLUMN_NAME IN (\'NAMA_DEPARTEMENT\', \'NAMA_DEPARTEMEN\')'
                );
                $statement->execute( [ 'table_name' => 'HRS_DETAIL_INFO_LOWONGAN' ] );
                $cols = $statement->fetchAll( PDO::FETCH_COLUMN );
                if ( in_array( 'NAMA_DEPARTEMENT', $cols, true ) ) {
                    $this->detail_vacancy_department_name_column = 'd.nama_departement';
                } elseif ( in_array( 'NAMA_DEPARTEMEN', $cols, true ) ) {
                    $this->detail_vacancy_department_name_column = 'd.nama_departemen';
                } else {
                    $this->detail_vacancy_department_name_column = 'CAST(NULL AS VARCHAR2(255))';
                }
            } catch ( Throwable $exception ) {
                $this->detail_vacancy_department_name_column = 'd.nama_departement';
            }
        }

        return $this->detail_vacancy_department_name_column;
    }

    private function get_landing_department_id_column(): string {
        if ( null === $this->landing_department_id_column ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COLUMN_NAME FROM USER_TAB_COLUMNS WHERE TABLE_NAME = :table_name AND COLUMN_NAME IN (\'DEPARTEMEN_ID\', \'DEPARTEMENT_ID\')'
                );
                $statement->execute( [ 'table_name' => 'HRS_KOLOM_LANDING_PENDAFTARAN' ] );
                $cols = $statement->fetchAll( PDO::FETCH_COLUMN );
                if ( in_array( 'DEPARTEMEN_ID', $cols, true ) ) {
                    $this->landing_department_id_column = 'k.departemen_id';
                } elseif ( in_array( 'DEPARTEMENT_ID', $cols, true ) ) {
                    $this->landing_department_id_column = 'k.departement_id';
                } else {
                    $this->landing_department_id_column = 'CAST(NULL AS NUMBER)';
                }
            } catch ( Throwable $exception ) {
                $this->landing_department_id_column = 'k.departemen_id';
            }
        }

        return $this->landing_department_id_column;
    }

    private function get_landing_department_name_column(): string {
        if ( null === $this->landing_department_name_column ) {
            try {
                $statement = $this->get_connection()->prepare(
                    'SELECT COLUMN_NAME FROM USER_TAB_COLUMNS WHERE TABLE_NAME = :table_name AND COLUMN_NAME IN (\'NAMA_DEPARTEMEN\', \'NAMA_DEPARTEMENT\')'
                );
                $statement->execute( [ 'table_name' => 'HRS_KOLOM_LANDING_PENDAFTARAN' ] );
                $cols = $statement->fetchAll( PDO::FETCH_COLUMN );
                if ( in_array( 'NAMA_DEPARTEMEN', $cols, true ) ) {
                    $this->landing_department_name_column = 'k.nama_departemen';
                } elseif ( in_array( 'NAMA_DEPARTEMENT', $cols, true ) ) {
                    $this->landing_department_name_column = 'k.nama_departement';
                } else {
                    $this->landing_department_name_column = 'CAST(NULL AS VARCHAR2(255))';
                }
            } catch ( Throwable $exception ) {
                $this->landing_department_name_column = 'k.nama_departemen';
            }
        }

        return $this->landing_department_name_column;
    }

    private function get_vacancy_department_id_expression(): string {
        return 'NVL(' . $this->get_detail_vacancy_department_id_column() . ', ' . $this->get_landing_department_id_column() . ')';
    }

    private function get_vacancy_department_name_expression(): string {
        return 'NVL(' . $this->get_detail_vacancy_department_name_column() . ', ' . $this->get_landing_department_name_column() . ')';
    }

    private function is_valid_oracle_date( string $date ): bool {
        $parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
        $errors = DateTimeImmutable::getLastErrors();
        return $parsed instanceof DateTimeImmutable
            && $parsed->format( 'Y-m-d' ) === $date
            && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) );
    }

    /** @return array<string, string>|null */
    public function get_interview_booking( string $token ): ?array {
        $rows = $this->fetch_all(
            'SELECT interview_date AS date, start_time AS start, end_time AS end, status FROM daw_interview_bookings WHERE application_token = :token',
            [ 'token' => $token ]
        );
        return $rows[0] ?? null;
    }

    /** @return array{success: bool, error?: string} */
    public function save_interview_booking( string $token, string $date, string $start, string $end ): array {
        try {
            $statement = $this->get_connection()->prepare(
                'INSERT INTO daw_interview_bookings (application_token, interview_date, start_time, end_time, status, created_at) VALUES (:token, :date_value, :start_time, :end_time, :status, CURRENT_TIMESTAMP)'
            );
            $statement->execute( [ 'token' => $token, 'date_value' => $date, 'start_time' => $start, 'end_time' => $end, 'status' => 'Confirmed' ] );
            return [ 'success' => true ];
        } catch ( PDOException $exception ) {
            error_log( 'Interview booking save failed: ' . $exception->getMessage() );
            return [ 'success' => false, 'error' => 'Booking jadwal gagal disimpan. Silakan coba lagi.' ];
        } catch ( RuntimeException $exception ) {
            $this->log_error( 'Interview booking save failed', $exception );
            return [ 'success' => false, 'error' => 'Koneksi database belum tersedia. Silakan coba lagi nanti.' ];
        }
    }

    public function is_configured(): bool {
        return $this->oracle->is_configured();
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<int, array<string, mixed>>
     */
    private function fetch_all( string $sql, array $parameters = [] ): array {
        try {
            $sql = $this->normalize_psychotest_question_id_sql( $sql );
            $statement = $this->get_connection()->prepare( $sql );
            $statement->execute( $parameters );
            $rows = [];
            // Read CLOB locators before fetching another row; PDO_OCI can reuse them.
            while ( false !== ( $row = $statement->fetch( PDO::FETCH_ASSOC ) ) ) {
                foreach ( $row as &$value ) {
                    if ( is_resource( $value ) || ( is_object( $value ) && method_exists( $value, 'load' ) ) ) {
                        $value = $this->oracle_lob_to_string( $value );
                    }
                }
                unset( $value );
                $rows[] = $row;
            }
            return $rows;
        } catch ( PDOException | RuntimeException $exception ) {
            $this->last_error = $exception->getMessage();
            $this->log_error( 'Recruitment Oracle query failed', $exception );
            return [];
        }
    }

    private function normalize_psychotest_question_id_sql( string $sql ): string {
        if ( false === strpos( $sql, 'PEERTANYAAN_PSIKOTES_ID' ) ) {
            return $sql;
        }

        return self::replace_psychotest_question_id_column( $sql, $this->get_psychotest_question_id_column() );
    }

    private function get_psychotest_question_id_column(): string {
        if ( null !== $this->psychotest_question_id_column ) {
            return $this->psychotest_question_id_column;
        }

        $statement = $this->get_connection()->query(
            'SELECT cc.COLUMN_NAME
             FROM USER_CONSTRAINTS c
             JOIN USER_CONS_COLUMNS cc
               ON cc.CONSTRAINT_NAME = c.CONSTRAINT_NAME
              AND cc.TABLE_NAME = c.TABLE_NAME
             WHERE c.TABLE_NAME = \'HRS_PERTANYAAN_PSIKOTES\'
               AND c.CONSTRAINT_TYPE = \'P\'
               AND cc.COLUMN_NAME IN (\'PEERTANYAAN_PSIKOTES_ID\', \'PERTANYAAN_PSIKOTES_ID\')'
        );
        $this->psychotest_question_id_column = self::resolve_psychotest_question_id_column(
            $statement->fetchAll( PDO::FETCH_COLUMN )
        );
        return $this->psychotest_question_id_column;
    }

    /**
     * @param array<int, string> $columns
     */
    private static function resolve_psychotest_question_id_column( array $columns ): string {
        $supported_columns = array_values(
            array_unique(
                array_intersect( [ 'PEERTANYAAN_PSIKOTES_ID', 'PERTANYAAN_PSIKOTES_ID' ], $columns )
            )
        );
        if ( 1 !== count( $supported_columns ) ) {
            throw new RuntimeException( 'Oracle psychotest question table has no unambiguous supported primary-key column.' );
        }
        return $supported_columns[0];
    }

    private static function replace_psychotest_question_id_column( string $sql, string $column ): string {
        if ( ! in_array( $column, [ 'PEERTANYAAN_PSIKOTES_ID', 'PERTANYAAN_PSIKOTES_ID' ], true ) ) {
            throw new RuntimeException( 'Oracle psychotest question primary-key column is not supported.' );
        }
        return str_replace( 'PEERTANYAAN_PSIKOTES_ID', $column, $sql );
    }

                /**
                 * @return array<int, array<string, mixed>>
                 */
                private function load_psychotest_catalog( bool $include_inactive = false, bool $include_inactive_questions = false, string $test_key_filter = '' ): array {
                    $test_filters = [];
                    if ( ! $include_inactive ) {
                        $test_filters[] = 'NVL(t.IS_ACTIVE, 0) = 1';
                    }
                    if ( 'iq' === $test_key_filter ) {
                        $test_filters[] = "(UPPER(t.JUDUL) LIKE '%IQ%' OR UPPER(t.JUDUL) LIKE '%KOGNITIF%' OR UPPER(t.JUDUL) LIKE '%TIKI%')";
                    }
                    $test_filter = $test_filters ? 'WHERE ' . implode( ' AND ', $test_filters ) : '';
                    $question_filter = $include_inactive_questions ? '' : ' AND NVL(q.IS_ACTIVE, 1) = 1';
                    $rows = $this->fetch_all(
                        'SELECT t.TES_PSIKOLOGI_ID AS "test_id", t.JUDUL AS "test_title", t.PETUNJUK_PENGERJAAN AS "instructions", t.DURASI_PENGERJAAN AS "duration", t.JUMLAH_SOAL AS "question_count", t.IS_ACTIVE AS "test_active", t.URUTAN_TAMPILAN AS "test_order", TO_CHAR(t.UPDATED_AT, \'YYYY-MM-DD HH24:MI:SS\') AS "updated_at", q.PEERTANYAAN_PSIKOTES_ID AS "question_id", q.TEKS_PERTANYAAN AS "question_text", q.PEMBAHASAN AS "question_explanation", q.IS_ACTIVE AS "question_active", q.JENIS_PERTANYAAN AS "question_type", q.DISPLAY_ORDER AS "question_order", a.JAWABAN_PSIKOTES_ID AS "choice_id", a.JAWABAN_TEKS AS "choice_text", a.APAKAH_BENAR AS "choice_is_correct", a.URUTAN_TAMPILAN AS "choice_order", a.NILAI AS "choice_score" FROM HRS_TES_PSIKOLOGI t LEFT JOIN HRS_PERTANYAAN_PSIKOTES q ON q.TES_PSIKOLOGI_ID = t.TES_PSIKOLOGI_ID' . $question_filter . ' LEFT JOIN HRS_JAWABAN_PSIKOTES a ON a.PERTANYAAN_PSIKOTES_ID = q.PEERTANYAAN_PSIKOTES_ID ' . $test_filter . ' ORDER BY NVL(t.URUTAN_TAMPILAN, t.TES_PSIKOLOGI_ID), t.TES_PSIKOLOGI_ID, NVL(q.DISPLAY_ORDER, q.PEERTANYAAN_PSIKOTES_ID), q.PEERTANYAAN_PSIKOTES_ID, NVL(a.URUTAN_TAMPILAN, a.JAWABAN_PSIKOTES_ID), a.JAWABAN_PSIKOTES_ID'
                    );
                    $tests = [];
                    foreach ( $rows as $row ) {
                        $test_id = absint( $row['test_id'] ?? 0 );
                        if ( $test_id < 1 ) {
                            continue;
                        }
                        if ( ! isset( $tests[ $test_id ] ) ) {
                            $title = (string) ( $row['test_title'] ?? '' );
                            $test_key = $this->psychotest_test_key( $title );
                            if ( '' === $test_key ) {
                                continue;
                            }
                            $tests[ $test_id ] = [
                                'ID' => $test_id,
                                'TITLE' => $title,
                                'INSTRUCTIONS' => (string) ( $row['instructions'] ?? '' ),
                                'DURATION' => absint( $row['duration'] ?? 0 ),
                                'QUESTION_COUNT' => absint( $row['question_count'] ?? 0 ),
                                'active' => absint( $row['test_active'] ?? 0 ),
                                'test_key' => $test_key,
                                'order' => absint( $row['test_order'] ?? $test_id ),
                                'updated_at' => (string) ( $row['updated_at'] ?? '' ),
                                'subtest' => 'iq' === $test_key
                                    ? $this->psychotest_iq_subtest( $title, count( array_filter( $tests, static fn ( array $test ): bool => 'iq' === $test['test_key'] ) ) )
                                    : '',
                                'questions_by_id' => [],
                            ];
                        }

                        $question_id = absint( $row['question_id'] ?? 0 );
                        if ( $question_id < 1 ) {
                            continue;
                        }
                        if ( ! isset( $tests[ $test_id ]['questions_by_id'][ $question_id ] ) ) {
                            $question_text = (string) ( $row['question_text'] ?? '' );
                            $prompt = $this->decode_psychotest_prompt( $question_text );
                            $image_url = $this->decode_psychotest_image_url( $question_text );
                            $items = in_array( $tests[ $test_id ]['test_key'], [ 'disc', 'papi' ], true )
                                ? $this->decode_psychotest_items( $question_text )
                                : [];
                            $tests[ $test_id ]['questions_by_id'][ $question_id ] = [
                                'id' => $question_id,
                                'prompt' => $prompt,
                                'image_url' => $image_url,
                                'items' => $items,
                                'explanation' => (string) ( $row['question_explanation'] ?? '' ),
                                'is_active' => absint( $row['question_active'] ?? 1 ),
                                'type' => $this->psychotest_question_type( (string) ( $row['question_type'] ?? '' ), $tests[ $test_id ]['test_key'] ),
                                'number' => absint( $row['question_order'] ?? $question_id ),
                                'choices' => [],
                            ];
                        }
                        $choice_id = absint( $row['choice_id'] ?? 0 );
                        if ( $choice_id > 0 ) {
                            $choice_raw = (string) ( $row['choice_text'] ?? '' );
                            $tests[ $test_id ]['questions_by_id'][ $question_id ]['choices'][] = [
                                'id' => $choice_id,
                                'text' => $this->decode_choice_text( $choice_raw ),
                                'image_url' => $this->decode_choice_image_url( $choice_raw ),
                                'is_correct' => absint( $row['choice_is_correct'] ?? 0 ),
                                'score' => (float) ( $row['choice_score'] ?? 0 ),
                            ];
                        }
                    }

                    foreach ( $tests as &$test ) {
                        $questions = array_values( $test['questions_by_id'] );
                        usort( $questions, static fn ( array $first, array $second ): int => $first['number'] <=> $second['number'] );
                        foreach ( $questions as $index => &$question ) {
                            usort( $question['choices'], static fn ( array $first, array $second ): int => $first['id'] <=> $second['id'] );
                            $question['number'] = $index + 1;
                        }
                        unset( $question );
                        $test['questions'] = $questions;
                        unset( $test['questions_by_id'] );
                        $test['QUESTION_COUNT'] = 'pauli' === $test['test_key']
                            ? count( $questions ) * 900
                            : count( $questions );
                        if ( 'pauli' === $test['test_key'] ) {
                            $test['DURATION'] = count( $questions ) * 3;
                        }
                    }
                    unset( $test );
                    usort( $tests, static fn ( array $first, array $second ): int => $first['order'] <=> $second['order'] );
                    return array_values( $tests );
                }

                /**
                 * @param array<int|string, array<string, mixed>> $tests
                 * @return array<int|string, array<string, mixed>>
                 */
                private function strip_psychotest_question_metadata( array $tests ): array {
                    foreach ( $tests as &$test ) {
                        foreach ( $test['questions'] as &$question ) {
                            unset( $question['explanation'], $question['is_active'] );
                        }
                        unset( $question );
                    }
                    unset( $test );
                    return $tests;
                }

                private function psychotest_test_key( string $title ): string {
                    $title = strtoupper( $title );
                    foreach ( [
                        'pauli' => 'PAULI',
                        'disc' => 'DISC',
                        'papi' => 'PAPI',
                        'grit' => 'GRIT',
                        'diversity' => 'DIVERSITY',
                        'humility' => 'HUMILITY',
                        'integrity' => 'INTEGRITY',
                    ] as $key => $needle ) {
                        if ( false !== strpos( $title, $needle ) ) {
                            return $key;
                        }
                    }
                    return false !== strpos( $title, 'IQ' ) || false !== strpos( $title, 'KOGNITIF' ) || false !== strpos( $title, 'TIKI' ) ? 'iq' : '';
                }

                private function psychotest_iq_subtest( string $title, int $index ): string {
                    $title = strtoupper( $title );
                    $subtests = [
                        'verbal_analogy' => [ 'VERBAL', 'ANALOGY', 'ANALOGI' ],
                        'reading_comprehension' => [ 'READING', 'COMPREHENSION', 'MEMBACA', 'BACAAN' ],
                        'deductive_reasoning' => [ 'DEDUCTIVE', 'DEDUKTIF' ],
                        'quantitative_reasoning' => [ 'QUANTITATIVE', 'KUANTITATIF', 'BERHITUNG', 'ANGKA', 'NUMBER' ],
                        'spatial_ability' => [ 'SPATIAL', 'SPASIAL', 'GABUNGAN', 'BAGIAN', 'ASSEMBLY' ],
                        'inductive_reasoning' => [ 'INDUCTIVE', 'INDUKTIF', 'ABSTRAKSI', 'NONVERBAL', 'ABSTRACTION' ],
                        'iq_numbers' => [ 'IQ_NUMBERS' ],
                        'iq_assembly' => [ 'IQ_ASSEMBLY' ],
                        'iq_words' => [ 'IQ_WORDS', 'HUBUNGAN', 'KATA' ],
                        'iq_abstraction' => [ 'IQ_ABSTRACTION' ],
                    ];
                    foreach ( $subtests as $key => $keywords ) {
                        foreach ( $keywords as $keyword ) {
                            if ( false !== strpos( $title, $keyword ) ) {
                                return $key;
                            }
                        }
                    }
                    if ( preg_match( '/(?:IQ\s*[-:]?\s*)?([1-6])(?:\D|$)/', $title, $matches ) ) {
                        return array_keys( $subtests )[ (int) $matches[1] - 1 ] ?? '';
                    }
                    return array_keys( $subtests )[ $index ] ?? '';
                }

                private function psychotest_question_type( string $type, string $test_key ): string {
                    if ( in_array( $test_key, [ 'disc', 'papi', 'grit', 'diversity', 'humility', 'integrity' ], true ) ) {
                        return 'paired';
                    }
                    if ( 'pauli' === $test_key ) {
                        return 'numeric';
                    }
                    return $this->psychotest_allows_multiple_answers( $type ) ? 'multi_select' : 'multiple_choice';
                }

                private function psychotest_allows_multiple_answers( string $type ): bool {
                    return in_array( strtolower( trim( $type ) ), [ 'multi_select', 'multiple_select' ], true );
                }

                private function decode_psychotest_prompt( string $text ): string {
                    $decoded = json_decode( $text, true );
                    if ( is_array( $decoded ) && isset( $decoded['prompt'] ) && is_string( $decoded['prompt'] ) ) {
                        return trim( $decoded['prompt'] );
                    }
                    return trim( $text );
                }

                private function decode_psychotest_image_url( string $text ): string {
                    $decoded = json_decode( $text, true );
                    if ( is_array( $decoded ) && isset( $decoded['image_url'] ) && is_string( $decoded['image_url'] ) ) {
                        return trim( $decoded['image_url'] );
                    }
                    return '';
                }

                private function decode_choice_text( string $text ): string {
                    $decoded = json_decode( $text, true );
                    if ( is_array( $decoded ) && isset( $decoded['text'] ) && is_string( $decoded['text'] ) ) {
                        return trim( $decoded['text'] );
                    }
                    return trim( $text );
                }

                private function decode_choice_image_url( string $text ): string {
                    $decoded = json_decode( $text, true );
                    if ( is_array( $decoded ) && isset( $decoded['image_url'] ) && is_string( $decoded['image_url'] ) ) {
                        return trim( $decoded['image_url'] );
                    }
                    return '';
                }

                /**
                 * @return array<int, string>
                 */
                private function decode_psychotest_items( string $text ): array {
                    $decoded = json_decode( $text, true );
                    if ( is_array( $decoded ) ) {
                        $values = isset( $decoded['items'] ) && is_array( $decoded['items'] )
                            ? $decoded['items']
                            : $decoded;
                        $items = array_values( array_filter( $values, 'is_string' ) );
                    } else {
                        $items = preg_split( '/\r\n|\r|\n/', $text ) ?: [];
                    }
                    return array_values( array_filter( array_map( 'trim', $items ), static fn ( string $item ): bool => '' !== $item ) );
                }

                /**
                 * @return array<string, mixed>|null
                 */
                private function find_psychotest_question( int $question_id ): ?array {
                    foreach ( $this->load_psychotest_catalog( true, true ) as $test ) {
                        foreach ( $test['questions'] as $question ) {
                            if ( $question_id === (int) $question['id'] ) {
                                return [
                                    'test_id' => $test['ID'],
                                    'test_key' => $test['test_key'],
                                    'subtest' => $test['subtest'],
                                    'choices' => $question['choices'],
                                    'explanation' => $question['explanation'],
                                    'is_active' => $question['is_active'],
                                ];
                            }
                        }
                    }
                    return null;
                }

                /**
                 * @param array<string, mixed> $question
                 * @return array{success: bool, error?: string}
                 */
                private function save_psychotest_prompt( array $question, string $test_key ): array {
                    $question_id = absint( $question['id'] ?? 0 );
                    $prompt = trim( (string) ( $question['prompt'] ?? '' ) );
                    if ( $question_id < 1 || '' === $prompt || 4000 < strlen( $prompt ) ) {
                        return [ 'success' => false, 'error' => 'Isi soal tidak valid.' ];
                    }
                    $existing = $this->find_psychotest_question( $question_id );
                    if ( ! $existing || $test_key !== $existing['test_key'] ) {
                        return [ 'success' => false, 'error' => 'Soal tidak ditemukan pada jenis tes yang dipilih.' ];
                    }
                    $explanation = trim( (string) ( $question['explanation'] ?? '' ) );
                    $is_active = array_key_exists( 'is_active', $question )
                        ? ! empty( $question['is_active'] )
                        : 1 === (int) $existing['is_active'];
                    if ( 4000 < strlen( $explanation ) ) {
                        return [ 'success' => false, 'error' => 'Pembahasan maksimal 4.000 karakter.' ];
                    }

                    $connection = null;
                    try {
                        $connection = $this->get_connection();
                        $connection->beginTransaction();
                        $update = $connection->prepare(
                            $this->normalize_psychotest_question_id_sql( 'UPDATE HRS_PERTANYAAN_PSIKOTES SET TEKS_PERTANYAAN = TO_CLOB(:prompt), PEMBAHASAN = TO_CLOB(:explanation), IS_ACTIVE = :is_active WHERE PEERTANYAAN_PSIKOTES_ID = :question_id' )
                        );
                        $update->execute(
                            [
                                'prompt' => $prompt,
                                'explanation' => $explanation,
                                'is_active' => $is_active ? 1 : 0,
                                'question_id' => $question_id,
                            ]
                        );
                        if ( 1 !== $update->rowCount() ) {
                            throw new InvalidArgumentException( 'Question not found.' );
                        }
                        $this->touch_psychotest( $connection, (int) $existing['test_id'] );
                        $connection->commit();
                        return [ 'success' => true ];
                    } catch ( InvalidArgumentException $exception ) {
                        if ( $connection instanceof PDO && $connection->inTransaction() ) {
                            $connection->rollBack();
                        }
                        return [ 'success' => false, 'error' => 'Soal tidak ditemukan.' ];
                    } catch ( PDOException | RuntimeException $exception ) {
                        if ( $connection instanceof PDO && $connection->inTransaction() ) {
                            $connection->rollBack();
                        }
                        $this->log_oracle_failure( 'Psychotest question update failed', $exception );
                        return [ 'success' => false, 'error' => 'Soal gagal disimpan ke Oracle.' ];
                    }
                }

                private function touch_psychotest( PDO $connection, int $test_id ): void {
                    $test_query = $connection->prepare(
                        'SELECT JUDUL FROM HRS_TES_PSIKOLOGI WHERE TES_PSIKOLOGI_ID = :test_id'
                    );
                    $test_query->execute( [ 'test_id' => $test_id ] );
                    $test_key = $this->psychotest_test_key( (string) $test_query->fetchColumn() );
                    $count_query = $connection->prepare(
                        'SELECT COUNT(*) FROM HRS_PERTANYAAN_PSIKOTES WHERE TES_PSIKOLOGI_ID = :test_id AND IS_ACTIVE = 1'
                    );
                    $count_query->execute( [ 'test_id' => $test_id ] );
                    $question_count = (int) $count_query->fetchColumn();
                    if ( 'pauli' === $test_key ) {
                        $question_count *= 900;
                    }
                    $statement = $connection->prepare(
                        'UPDATE HRS_TES_PSIKOLOGI SET JUMLAH_SOAL = :question_count, UPDATED_AT = CURRENT_TIMESTAMP WHERE TES_PSIKOLOGI_ID = :test_id'
                    );
                    $statement->execute( [ 'question_count' => $question_count, 'test_id' => $test_id ] );
                }

                private function question_belongs_to_test( int $test_id, int $question_id ): bool {
                    $rows = $this->fetch_all(
                        'SELECT COUNT(*) AS "question_count" FROM HRS_PERTANYAAN_PSIKOTES WHERE PEERTANYAAN_PSIKOTES_ID = :question_id AND TES_PSIKOLOGI_ID = :test_id',
                        [ 'question_id' => $question_id, 'test_id' => $test_id ]
                    );
                    return 1 === (int) ( $rows[0]['question_count'] ?? 0 );
                }

                /**
                 * @return array{expression: string, parameters: array<string, string>}
                 */
                private function create_clob_binding( string $name, string $value ): array {
                    $characters = preg_split( '//u', $value, -1, PREG_SPLIT_NO_EMPTY );
                    if ( false === $characters ) {
                        throw new InvalidArgumentException( 'Invalid UTF-8 assessment response.' );
                    }

                    $chunks = [];
                    $chunk = '';
                    foreach ( $characters as $character ) {
                        if ( '' !== $chunk && 1000 < strlen( $chunk ) + strlen( $character ) ) {
                            $chunks[] = $chunk;
                            $chunk = '';
                        }
                        $chunk .= $character;
                    }
                    if ( '' !== $chunk ) {
                        $chunks[] = $chunk;
                    }
                    if ( ! $chunks ) {
                        $chunks[] = '';
                    }

                    $parameters = [];
                    $expressions = [];
                    foreach ( $chunks as $index => $chunk ) {
                        $placeholder = $name . '_' . $index;
                        $parameters[ $placeholder ] = $chunk;
                        $expressions[] = 'TO_CLOB(:' . $placeholder . ')';
                    }

                    return [
                        'expression' => implode( ' || ', $expressions ),
                        'parameters' => $parameters,
                    ];
                }

                /**
                 * @return array{response_id: int}
                 */
                private function save_psychotest_response( PDO $connection, int $candidate_id, int $question_id, int $response_id, string $answer_json, float $score, int $max_answer_bytes = 4000 ): array {
                    if ( $candidate_id < 1 || $question_id < 1 || $max_answer_bytes < strlen( $answer_json ) ) {
                        throw new InvalidArgumentException( 'Invalid assessment response.' );
                    }
                    $answer_binding = $this->create_clob_binding( 'answer', $answer_json );
                    if ( $response_id > 0 ) {
                        $statement = $connection->prepare(
                            'UPDATE HRS_RESPON_PSIKOTES SET HASIL = \'SAVED\', TEKS_JAWABAN = ' . $answer_binding['expression'] . ', NILAI_DIPEROLEH = :score, DIJAWAB_PADA = CURRENT_TIMESTAMP, DIPERBARUI_PADA = CURRENT_TIMESTAMP WHERE RESPON_PSIKOTES_ID = :response_id AND KANDIDAT_ID = :candidate_id AND PERTANYAAN_PSIKOTES_ID = :question_id AND HASIL_TES_PSIKOLOGI_ID IS NULL'
                        );
                        $statement->execute(
                            array_merge(
                                $answer_binding['parameters'],
                                [
                                    'score' => $score,
                                    'response_id' => $response_id,
                                    'candidate_id' => $candidate_id,
                                    'question_id' => $question_id,
                                ]
                            )
                        );
                        if ( 1 !== $statement->rowCount() ) {
                            throw new InvalidArgumentException( 'Response is not editable.' );
                        }
                        return [ 'response_id' => $response_id ];
                    }

                    $statement = $connection->prepare(
                        'INSERT INTO HRS_RESPON_PSIKOTES (KANDIDAT_ID, PERTANYAAN_PSIKOTES_ID, HASIL, TEKS_JAWABAN, NILAI_DIPEROLEH, DIJAWAB_PADA, DIBUAT_PADA, DIPERBARUI_PADA) VALUES (:candidate_id, :question_id, \'SAVED\', ' . $answer_binding['expression'] . ', :score, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) RETURNING RESPON_PSIKOTES_ID INTO :response_id'
                    );
                    $new_response_id = 0;
                    $statement->bindValue( ':candidate_id', $candidate_id, PDO::PARAM_INT );
                    $statement->bindValue( ':question_id', $question_id, PDO::PARAM_INT );
                    foreach ( $answer_binding['parameters'] as $placeholder => $value ) {
                        $statement->bindValue( ':' . $placeholder, $value, PDO::PARAM_STR );
                    }
                    $statement->bindValue( ':score', $score );
                    $statement->bindParam( ':response_id', $new_response_id, PDO::PARAM_INT | PDO::PARAM_INPUT_OUTPUT, 19 );
                    $statement->execute();
                    if ( $new_response_id < 1 ) {
                        throw new RuntimeException( 'Oracle did not return a response ID.' );
                    }
                    return [ 'response_id' => $new_response_id ];
                }

                /**
                 * @param array<int, int> $response_ids
                 * @return array{success: bool, result_id?: int, score?: int, error?: string}
                 */
                private function complete_psychotest_result( int $candidate_id, int $application_id, int $test_id, string $started_at, array $response_ids ): array {
                    $response_ids = array_values( array_unique( array_filter( array_map( 'absint', $response_ids ) ) ) );
                    if ( $candidate_id < 1 || $application_id < 1 || $test_id < 1 || ! preg_match( '/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $started_at ) ) {
                        return [ 'success' => false, 'error' => 'Data penyelesaian tes tidak valid.' ];
                    }
                    $connection = null;
                    try {
                        $connection = $this->get_connection();
                        $connection->beginTransaction();
                        $application_check = $connection->prepare(
                            'SELECT COUNT(*) FROM HRS_LAMARAN l
                             JOIN HRS_PROFILE_KANDIDAT_LOGIN pkl ON pkl.PROFILE_KANDIDAT_LOGIN = l.PROFILE_KANDIDAT_ID
                             WHERE l.LAMARAN_ID = :application_id AND pkl.KANDIDAT_ID = :candidate_id'
                        );
                        $application_check->execute( [ 'application_id' => $application_id, 'candidate_id' => $candidate_id ] );
                        if ( 1 !== (int) $application_check->fetchColumn() ) {
                            throw new InvalidArgumentException( 'Assessment application does not match this candidate.' );
                        }
                        if ( $response_ids ) {
                            $placeholders = [];
                            $parameters = [ 'candidate_id' => $candidate_id, 'test_id' => $test_id ];
                            foreach ( $response_ids as $index => $response_id ) {
                                $placeholder = 'response_' . $index;
                                $placeholders[] = ':' . $placeholder;
                                $parameters[ $placeholder ] = $response_id;
                            }
                            $check = $connection->prepare(
                                $this->normalize_psychotest_question_id_sql(
                                    'SELECT COUNT(*) AS "response_count", NVL(SUM(r.NILAI_DIPEROLEH), 0) AS "score" FROM HRS_RESPON_PSIKOTES r JOIN HRS_PERTANYAAN_PSIKOTES q ON q.PEERTANYAAN_PSIKOTES_ID = r.PERTANYAAN_PSIKOTES_ID WHERE r.KANDIDAT_ID = :candidate_id AND q.TES_PSIKOLOGI_ID = :test_id AND r.RESPON_PSIKOTES_ID IN (' . implode( ', ', $placeholders ) . ') AND r.HASIL_TES_PSIKOLOGI_ID IS NULL'
                                )
                            );
                            $check->execute( $parameters );
                            $record = $check->fetch( PDO::FETCH_ASSOC );
                            if ( ! is_array( $record ) || count( $response_ids ) !== (int) $record['response_count'] ) {
                                throw new InvalidArgumentException( 'Assessment responses do not match this candidate and test.' );
                            }
                            $score = (float) $record['score'];
                        } else {
                            $score = 0.0;
                        }

                        $insert = $connection->prepare(
                            'INSERT INTO HRS_HASIL_TES_PSIKOLOGI (KANDIDAT_ID, LAMARAN_ID, MULAI_PADA, DIKUMPULKAN_PADA, NILAI, TES_PSIKOLOGI_ID) VALUES (:candidate_id, :application_id, TO_TIMESTAMP(:started_at, \'YYYY-MM-DD HH24:MI:SS\'), CURRENT_TIMESTAMP, :score, :test_id) RETURNING HASIL_TES_PSIKOLOGI INTO :result_id'
                        );
                        $result_id = 0;
                        $insert->bindValue( ':candidate_id', $candidate_id, PDO::PARAM_INT );
                        $insert->bindValue( ':application_id', $application_id, PDO::PARAM_INT );
                        $insert->bindValue( ':started_at', $started_at, PDO::PARAM_STR );
                        $insert->bindValue( ':score', $score );
                        $insert->bindValue( ':test_id', $test_id, PDO::PARAM_INT );
                        $insert->bindParam( ':result_id', $result_id, PDO::PARAM_INT | PDO::PARAM_INPUT_OUTPUT, 19 );
                        $insert->execute();
                        if ( $result_id < 1 ) {
                            throw new RuntimeException( 'Oracle did not return a result ID.' );
                        }

                        if ( $response_ids ) {
                            $update = $connection->prepare(
                                'UPDATE HRS_RESPON_PSIKOTES SET HASIL_TES_PSIKOLOGI_ID = :result_id WHERE KANDIDAT_ID = :candidate_id AND RESPON_PSIKOTES_ID IN (' . implode( ', ', $placeholders ) . ') AND HASIL_TES_PSIKOLOGI_ID IS NULL'
                            );
                            $update_parameters = [
                                'result_id' => $result_id,
                                'candidate_id' => $candidate_id,
                            ];
                            foreach ( $response_ids as $index => $response_id ) {
                                $update_parameters['response_' . $index] = $response_id;
                            }
                            $update->execute( $update_parameters );
                            if ( count( $response_ids ) !== $update->rowCount() ) {
                                throw new InvalidArgumentException( 'Assessment responses could not be linked to the result.' );
                            }
                        }
                        $connection->commit();
                        return [ 'success' => true, 'result_id' => $result_id, 'score' => (int) round( $score ) ];
                    } catch ( InvalidArgumentException $exception ) {
                        if ( $connection instanceof PDO && $connection->inTransaction() ) {
                            $connection->rollBack();
                        }
                        return [ 'success' => false, 'error' => 'Jawaban tes tidak cocok dengan sesi kandidat dan lamaran.' ];
                    } catch ( PDOException | RuntimeException $exception ) {
                        if ( $connection instanceof PDO && $connection->inTransaction() ) {
                            $connection->rollBack();
                        }
                        $this->log_oracle_failure( 'Psychotest result save failed', $exception );
                        return [ 'success' => false, 'error' => 'Hasil tes gagal disimpan ke Oracle.' ];
                    }
                }

    private function get_connection(): PDO {
        return $this->oracle->get_connection();
    }

    /**
     * @param array<string, mixed> $details
     */
    private function save_applicant_profile_details( PDO $connection, string $profile_id, array $details ): void {
        $json = json_encode( $details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        if ( false === $json ) {
            throw new RuntimeException( 'Applicant profile details could not be encoded.' );
        }

        $characters = preg_split( '//u', $json, -1, PREG_SPLIT_NO_EMPTY );
        if ( false === $characters ) {
            throw new RuntimeException( 'Applicant profile details could not be split for Oracle.' );
        }

        $chunks = [];
        $chunk = '';
        foreach ( $characters as $character ) {
            if ( '' !== $chunk && 1000 < strlen( $chunk ) + strlen( $character ) ) {
                $chunks[] = $chunk;
                $chunk = '';
            }
            $chunk .= $character;
        }
        if ( '' !== $chunk ) {
            $chunks[] = $chunk;
        }

        $profile_data_expression = implode(
            ' || ',
            array_map(
                static fn ( int $index ): string => 'TO_CLOB(:profile_data_' . $index . ')',
                array_keys( $chunks )
            )
        );
        $lookup = $connection->prepare( 'SELECT COUNT(*) FROM HRS_PROFIL_KANDIDAT_DETAIL WHERE KANDIDAT_ID = :profile_id' );
        $lookup->execute( [ 'profile_id' => $profile_id ] );
        $exists = 0 < (int) $lookup->fetchColumn();
        $statement = $exists
            ? $connection->prepare( 'UPDATE HRS_PROFIL_KANDIDAT_DETAIL SET DATA_PROFIL = ' . $profile_data_expression . ', DIPERBARUI_PADA = CURRENT_TIMESTAMP WHERE KANDIDAT_ID = :profile_id' )
            : $connection->prepare( 'INSERT INTO HRS_PROFIL_KANDIDAT_DETAIL (KANDIDAT_ID, DATA_PROFIL, DIBUAT_PADA, DIPERBARUI_PADA) VALUES (:profile_id, ' . $profile_data_expression . ', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)' );
        $statement->bindValue( ':profile_id', (int) $profile_id, PDO::PARAM_INT );
        foreach ( $chunks as $index => $profile_data_chunk ) {
            $statement->bindValue( ':profile_data_' . $index, $profile_data_chunk, PDO::PARAM_STR );
        }
        $statement->execute();
    }

    /** @return array<string, mixed> */
    private function decode_applicant_profile_details( $value ): array {
        $json = $this->oracle_lob_to_string( $value );
        if ( '' === $json ) {
            return [];
        }
        $details = json_decode( $json, true );
        if ( ! is_array( $details ) ) {
            error_log( 'Applicant profile details contain invalid JSON: ' . json_last_error_msg() );
            return [];
        }
        return $details;
    }

    /** @param mixed $value */
    private function oracle_lob_to_string( $value ): string {
        if ( is_resource( $value ) ) {
            try {
                $content = stream_get_contents( $value );
                if ( false === $content ) {
                    throw new RuntimeException( 'An Oracle LOB value could not be read.' );
                }
                return $content;
            } finally {
                fclose( $value );
            }
        }

        if ( is_object( $value ) && method_exists( $value, 'load' ) ) {
            try {
                return (string) $value->load();
            } finally {
                if ( method_exists( $value, 'free' ) ) {
                    $value->free();
                } elseif ( method_exists( $value, 'close' ) ) {
                    $value->close();
                }
            }
        }

        return is_scalar( $value ) ? (string) $value : '';
    }

    private function log_oracle_failure( string $context, Throwable $exception ): void {
        $this->last_error = $exception->getMessage();
        if ( $exception instanceof PDOException && is_array( $exception->errorInfo ) ) {
            $sql_state = (string) ( $exception->errorInfo[0] ?? $exception->getCode() );
            $oracle_code = (string) ( $exception->errorInfo[1] ?? '' );
            $oracle_message = trim( (string) ( $exception->errorInfo[2] ?? $exception->getMessage() ) );
            error_log( sprintf( '%s (SQLSTATE %s, Oracle error %s): %s', $context, $sql_state, $oracle_code, $oracle_message ) );
            return;
        }

        error_log( $context . ': ' . $exception->getMessage() );
    }

    private function log_error( string $context, Throwable $exception ): void {
        $this->last_error = $exception->getMessage();
        $previous = $exception->getPrevious();
        $details = $previous ? $previous->getMessage() : $exception->getMessage();
        error_log( $context . ': ' . $details );
    }

    private function generate_application_token(): string {
        return 'DAW-' . gmdate( 'Y' ) . '-' . strtoupper( rtrim( strtr( base64_encode( random_bytes( 6 ) ), '+/', '-_' ), '=' ) );
    }

    private function is_unique_violation( PDOException $exception ): bool {
        return false !== stripos( $exception->getMessage(), 'ORA-00001' ) || false !== stripos( $exception->getMessage(), 'unique constraint' );
    }

    private function is_missing_schema_object( PDOException $exception ): bool {
        return false !== stripos( $exception->getMessage(), 'ORA-00942' )
            || false !== stripos( $exception->getMessage(), 'ORA-00904' );
    }

    /**
     * Resolves an ID to actual KANDIDAT_ID in HRS_PROFIL_KANDIDAT.
     */
    public function resolve_kandidat_id( int $id ): int {
        if ( $id <= 0 ) {
            return 0;
        }
        $rows = $this->fetch_all(
            'SELECT kandidat_id AS "id" FROM HRS_PROFILE_KANDIDAT_LOGIN WHERE profile_kandidat_login = :id',
            [ 'id' => $id ]
        );
        if ( ! empty( $rows[0]['id'] ) ) {
            return (int) $rows[0]['id'];
        }
        $rows = $this->fetch_all(
            'SELECT kandidat_id AS "id" FROM HRS_PROFIL_KANDIDAT WHERE kandidat_id = :id',
            [ 'id' => $id ]
        );
        if ( ! empty( $rows[0]['id'] ) ) {
            return (int) $rows[0]['id'];
        }
        return $id;
    }

    /**
     * Get offline psychotest assessment results for a candidate.
     *
     * @return array<string, mixed>|null
     */
    public function get_offline_psychotest_score( int $candidate_id, ?int $application_id = null ): ?array {
        $kandidat_id = $this->resolve_kandidat_id( $candidate_id );
        if ( $kandidat_id <= 0 || ( null !== $application_id && $application_id < 1 ) ) {
            return null;
        }

        // 1. Try to load rich offline data from HRS_PROFIL_KANDIDAT_DETAIL
        $details = $this->fetch_all(
            'SELECT DATA_PROFIL AS "details" FROM HRS_PROFIL_KANDIDAT_DETAIL WHERE KANDIDAT_ID = :id',
            [ 'id' => $kandidat_id ]
        );
        if ( ! empty( $details[0]['details'] ) ) {
            try {
                $parsed = $this->decode_applicant_profile_details( $details[0]['details'] );
                $offline_data = null !== $application_id
                    ? ( $parsed['offline_psychotest_by_application'][ (string) $application_id ] ?? null )
                    : ( $parsed['offline_psychotest'] ?? null );
                if ( is_array( $offline_data ) && ! empty( $offline_data ) ) {
                    return $offline_data;
                }
            } catch ( Throwable $t ) {
                // Ignore parse errors and fall through
            }
        }

        if ( null !== $application_id ) {
            return null;
        }

        // 2. Fallback to HRS_HASIL_TES_PSIKOLOGI
        $application_filter = null !== $application_id ? ' AND h.LAMARAN_ID = :application_id' : '';
        $parameters = [ 'id' => $kandidat_id ];
        if ( null !== $application_id ) {
            $parameters['application_id'] = $application_id;
        }
        $rows = $this->fetch_all(
            'SELECT * FROM (SELECT h.NILAI AS "score", TO_CHAR(h.DIKUMPULKAN_PADA, \'YYYY-MM-DD\') AS "test_date", t.JUDUL AS "title" FROM HRS_HASIL_TES_PSIKOLOGI h LEFT JOIN HRS_TES_PSIKOLOGI t ON t.TES_PSIKOLOGI_ID = h.TES_PSIKOLOGI_ID WHERE h.KANDIDAT_ID = :id' . $application_filter . ' ORDER BY h.DIKUMPULKAN_PADA DESC NULLS LAST, h.HASIL_TES_PSIKOLOGI DESC) WHERE ROWNUM = 1',
            $parameters
        );
        if ( ! empty( $rows[0] ) ) {
            return [
                'score_total'    => (float) $rows[0]['score'],
                'score_iq'       => '',
                'score_pauli'    => '',
                'score_disc'     => '',
                'score_papi'     => '',
                'recommendation' => '',
                'notes'          => '',
                'test_date'      => (string) ( $rows[0]['test_date'] ?? '' ),
                'evaluator'      => 'HR Recruitment',
                'is_offline'     => true,
            ];
        }

        return null;
    }

    /**
     * Save manually entered offline psychotest scores for HR.
     *
     * @param array<string, string|float|int> $subtest_scores
     * @return array{success: bool, error?: string}
     */
    public function save_offline_psychotest_score(
        int $candidate_id,
        int $application_id,
        float $total_score,
        array $subtest_scores = [],
        string $recommendation = '',
        string $notes = '',
        string $test_date = '',
        string $evaluator = ''
    ): array {
        $kandidat_id = $this->resolve_kandidat_id( $candidate_id );
        if ( $kandidat_id <= 0 || $application_id < 1 ) {
            return [ 'success' => false, 'error' => 'Kandidat tidak ditemukan.' ];
        }
        $application = $this->get_admin_application_profile( (string) $application_id );
        if ( $this->has_error() ) {
            return [ 'success' => false, 'error' => 'Lamaran tidak dapat diverifikasi.' ];
        }
        if ( ! is_array( $application ) || $kandidat_id !== absint( $application['application']['candidate_id'] ?? 0 ) ) {
            return [ 'success' => false, 'error' => 'Lamaran tidak sesuai dengan kandidat.' ];
        }

        if ( '' === trim( $test_date ) ) {
            $test_date = current_time( 'Y-m-d' );
        }
        $test_datetime = $test_date . ' ' . current_time( 'H:i:s' );

        $this->last_error = null;
        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();

            // 1. Fetch available tests from HRS_TES_PSIKOLOGI
            $test_rows = $this->fetch_all(
                'SELECT TES_PSIKOLOGI_ID AS "id", JUDUL AS "title" FROM HRS_TES_PSIKOLOGI ORDER BY NVL(URUTAN_TAMPILAN, TES_PSIKOLOGI_ID), TES_PSIKOLOGI_ID'
            );
            $tests_by_key = [];
            $primary_test_id = 0;
            foreach ( $test_rows as $tr ) {
                $tid = (int) ( $tr['id'] ?? 0 );
                $ttitle = strtoupper( (string) ( $tr['title'] ?? '' ) );
                if ( $tid <= 0 ) {
                    continue;
                }
                if ( 0 === $primary_test_id ) {
                    $primary_test_id = $tid;
                }
                if ( false !== strpos( $ttitle, 'IQ' ) ) {
                    $tests_by_key['iq'] = $tid;
                    $primary_test_id = $tid;
                } elseif ( false !== strpos( $ttitle, 'PAULI' ) ) {
                    $tests_by_key['pauli'] = $tid;
                } elseif ( false !== strpos( $ttitle, 'DISC' ) ) {
                    $tests_by_key['disc'] = $tid;
                } elseif ( false !== strpos( $ttitle, 'PAPI' ) ) {
                    $tests_by_key['papi'] = $tid;
                }
            }

            // Fallback primary test ID if none matched
            if ( $primary_test_id <= 0 ) {
                $create_stmt = $connection->prepare(
                    'INSERT INTO HRS_TES_PSIKOLOGI (JUDUL, PETUNJUK_PENGERJAAN, DURASI_PENGERJAAN, JUMLAH_SOAL, IS_ACTIVE, URUTAN_TAMPILAN, CREATED_AT, UPDATED_AT) ' .
                    'VALUES (:title, :instructions, 0, 0, 1, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) RETURNING TES_PSIKOLOGI_ID INTO :test_id'
                );
                $title_val = 'Tes Psikologi Offline';
                $instr_val = 'Tes psikologi offline / input manual';
                $create_stmt->bindValue( ':title', $title_val );
                $create_stmt->bindValue( ':instructions', $instr_val );
                $create_stmt->bindParam( ':test_id', $primary_test_id, PDO::PARAM_INT | PDO::PARAM_INPUT_OUTPUT, 19 );
                $create_stmt->execute();
            }

            // Upsert Primary Score in HRS_HASIL_TES_PSIKOLOGI
            $existing_primary = $this->fetch_all(
                'SELECT * FROM (SELECT HASIL_TES_PSIKOLOGI AS "id" FROM HRS_HASIL_TES_PSIKOLOGI WHERE KANDIDAT_ID = :candidate_id AND LAMARAN_ID = :application_id AND TES_PSIKOLOGI_ID = :test_id ORDER BY DIKUMPULKAN_PADA DESC NULLS LAST, HASIL_TES_PSIKOLOGI DESC) WHERE ROWNUM = 1',
                [ 'candidate_id' => $kandidat_id, 'application_id' => $application_id, 'test_id' => $primary_test_id ]
            );

            if ( ! empty( $existing_primary[0]['id'] ) ) {
                $update_stmt = $connection->prepare(
                    'UPDATE HRS_HASIL_TES_PSIKOLOGI SET NILAI = :score, DIKUMPULKAN_PADA = TO_TIMESTAMP(:completed_at, \'YYYY-MM-DD HH24:MI:SS\') WHERE HASIL_TES_PSIKOLOGI = :result_id'
                );
                $update_stmt->bindValue( ':score', $total_score );
                $update_stmt->bindValue( ':completed_at', $test_datetime );
                $update_stmt->bindValue( ':result_id', (int) $existing_primary[0]['id'], PDO::PARAM_INT );
                $update_stmt->execute();
            } else {
                $insert_stmt = $connection->prepare(
                    'INSERT INTO HRS_HASIL_TES_PSIKOLOGI (KANDIDAT_ID, LAMARAN_ID, MULAI_PADA, DIKUMPULKAN_PADA, NILAI, TES_PSIKOLOGI_ID) ' .
                    'VALUES (:candidate_id, :application_id, TO_TIMESTAMP(:started_at, \'YYYY-MM-DD HH24:MI:SS\'), TO_TIMESTAMP(:completed_at, \'YYYY-MM-DD HH24:MI:SS\'), :score, :test_id)'
                );
                $insert_stmt->bindValue( ':candidate_id', $kandidat_id, PDO::PARAM_INT );
                $insert_stmt->bindValue( ':application_id', $application_id, PDO::PARAM_INT );
                $insert_stmt->bindValue( ':started_at', $test_datetime );
                $insert_stmt->bindValue( ':completed_at', $test_datetime );
                $insert_stmt->bindValue( ':score', $total_score );
                $insert_stmt->bindValue( ':test_id', $primary_test_id, PDO::PARAM_INT );
                $insert_stmt->execute();
            }

            // Subtests handling in HRS_HASIL_TES_PSIKOLOGI
            foreach ( [ 'pauli', 'disc', 'papi' ] as $sub_key ) {
                if ( ! empty( $tests_by_key[ $sub_key ] ) && isset( $subtest_scores[ $sub_key ] ) && '' !== trim( (string) $subtest_scores[ $sub_key ] ) ) {
                    $sub_tid = $tests_by_key[ $sub_key ];
                    $sub_val = is_numeric( $subtest_scores[ $sub_key ] ) ? (float) $subtest_scores[ $sub_key ] : 1.0;

                    $exist_sub = $this->fetch_all(
                        'SELECT * FROM (SELECT HASIL_TES_PSIKOLOGI AS "id" FROM HRS_HASIL_TES_PSIKOLOGI WHERE KANDIDAT_ID = :candidate_id AND LAMARAN_ID = :application_id AND TES_PSIKOLOGI_ID = :test_id ORDER BY DIKUMPULKAN_PADA DESC NULLS LAST, HASIL_TES_PSIKOLOGI DESC) WHERE ROWNUM = 1',
                        [ 'candidate_id' => $kandidat_id, 'application_id' => $application_id, 'test_id' => $sub_tid ]
                    );
                    if ( ! empty( $exist_sub[0]['id'] ) ) {
                        $up_sub = $connection->prepare(
                            'UPDATE HRS_HASIL_TES_PSIKOLOGI SET NILAI = :score, DIKUMPULKAN_PADA = TO_TIMESTAMP(:completed_at, \'YYYY-MM-DD HH24:MI:SS\') WHERE HASIL_TES_PSIKOLOGI = :result_id'
                        );
                        $up_sub->bindValue( ':score', $sub_val );
                        $up_sub->bindValue( ':completed_at', $test_datetime );
                        $up_sub->bindValue( ':result_id', (int) $exist_sub[0]['id'], PDO::PARAM_INT );
                        $up_sub->execute();
                    } else {
                        $in_sub = $connection->prepare(
                            'INSERT INTO HRS_HASIL_TES_PSIKOLOGI (KANDIDAT_ID, LAMARAN_ID, MULAI_PADA, DIKUMPULKAN_PADA, NILAI, TES_PSIKOLOGI_ID) ' .
                            'VALUES (:candidate_id, :application_id, TO_TIMESTAMP(:started_at, \'YYYY-MM-DD HH24:MI:SS\'), TO_TIMESTAMP(:completed_at, \'YYYY-MM-DD HH24:MI:SS\'), :score, :test_id)'
                        );
                        $in_sub->bindValue( ':candidate_id', $kandidat_id, PDO::PARAM_INT );
                        $in_sub->bindValue( ':application_id', $application_id, PDO::PARAM_INT );
                        $in_sub->bindValue( ':started_at', $test_datetime );
                        $in_sub->bindValue( ':completed_at', $test_datetime );
                        $in_sub->bindValue( ':score', $sub_val );
                        $in_sub->bindValue( ':test_id', $sub_tid, PDO::PARAM_INT );
                        $in_sub->execute();
                    }
                }
            }

            // Save rich details to HRS_PROFIL_KANDIDAT_DETAIL
            $det_stmt = $connection->prepare( 'SELECT DATA_PROFIL FROM HRS_PROFIL_KANDIDAT_DETAIL WHERE KANDIDAT_ID = :candidate_id' );
            $det_stmt->execute( [ 'candidate_id' => $kandidat_id ] );
            $raw_prof = $det_stmt->fetchColumn();
            $prof_details = '' !== $raw_prof && false !== $raw_prof ? $this->decode_applicant_profile_details( $raw_prof ) : [];

            $prof_details['offline_psychotest_by_application'] = is_array( $prof_details['offline_psychotest_by_application'] ?? null )
                ? $prof_details['offline_psychotest_by_application']
                : [];
            $prof_details['offline_psychotest_by_application'][ (string) $application_id ] = [
                'score_total'    => $total_score,
                'score_iq'       => (string) ( $subtest_scores['iq'] ?? '' ),
                'score_pauli'    => (string) ( $subtest_scores['pauli'] ?? '' ),
                'score_disc'     => (string) ( $subtest_scores['disc'] ?? '' ),
                'score_papi'     => (string) ( $subtest_scores['papi'] ?? '' ),
                'recommendation' => trim( $recommendation ),
                'notes'          => trim( $notes ),
                'test_date'      => $test_date,
                'evaluator'      => trim( $evaluator ) ?: 'HR Recruitment',
                'is_offline'     => true,
                'updated_at'     => current_time( 'mysql' ),
            ];

            $this->save_applicant_profile_details( $connection, $kandidat_id, $prof_details );

            $connection->commit();
            return [ 'success' => true ];
        } catch ( Throwable $t ) {
            if ( $connection && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_error( 'Gagal menyimpan nilai psikotes offline', $t );
            return [ 'success' => false, 'error' => $t->getMessage() ];
        }
    }

    /**
     * Get synchronized candidate psychotest score breakdown and metrics.
     *
     * @param int $candidate_id
     * @return array<string, mixed>
     */
    public function get_candidate_psychotest_score_breakdown( int $candidate_id, ?int $application_id = null ): array {
        $kandidat_id = $this->resolve_kandidat_id( $candidate_id );
        if ( $kandidat_id <= 0 ) {
            return [
                'has_data' => false,
                'total_score' => 0,
                'total_correct' => 0,
                'total_wrong' => 0,
                'total_questions' => 0,
                'accuracy' => 0,
                'score_iq' => 0,
                'score_pauli' => '',
                'score_disc' => '',
                'score_papi' => '',
                'disc_type' => '',
                'recommendation' => 'Belum Mengikuti Tes',
                'is_offline' => false,
            ];
        }

        $profile = $this->get_admin_applicant( (string) $kandidat_id );
        $profile_details = is_array( $profile['profile_details'] ?? null ) ? $profile['profile_details'] : [];
        $offline_data = null !== $application_id
            ? ( $profile_details['offline_psychotest_by_application'][ (string) $application_id ] ?? [] )
            : ( $profile_details['offline_psychotest'] ?? [] );
        $offline_data = is_array( $offline_data ) ? $offline_data : [];

        // 1. Ambil data riil jawaban tes bernilai (IQ/TIKI & Pauli) dari HRS_RESPON_PSIKOTES
        // Abaikan soal kepribadian (DISC/PAPI) agar tidak terhitung sebagai jawaban salah.
        $total_answered = 0;
        $total_correct = 0;
        $total_wrong = 0;
        $score_total = 0.0;
        $has_db_responses = false;

        try {
            $result_application_filter = null !== $application_id ? ' AND h.LAMARAN_ID = :application_id' : '';
            $response_parameters = [ 'candidate_id' => $kandidat_id ];
            if ( null !== $application_id ) {
                $response_parameters['application_id'] = $application_id;
            }
            $response_stats = $this->fetch_all(
                'SELECT 
                    COUNT(r.RESPON_PSIKOTES_ID) AS "total_resp",
                    NVL(SUM(CASE WHEN r.NILAI_DIPEROLEH > 0 THEN 1 ELSE 0 END), 0) AS "correct_cnt",
                    NVL(SUM(CASE WHEN r.NILAI_DIPEROLEH <= 0 THEN 1 ELSE 0 END), 0) AS "wrong_cnt",
                    NVL(SUM(r.NILAI_DIPEROLEH), 0) AS "sum_score"
                FROM HRS_RESPON_PSIKOTES r
                JOIN HRS_HASIL_TES_PSIKOLOGI h ON h.HASIL_TES_PSIKOLOGI = r.HASIL_TES_PSIKOLOGI_ID AND h.KANDIDAT_ID = r.KANDIDAT_ID
                JOIN HRS_PERTANYAAN_PSIKOTES q ON q.PEERTANYAAN_PSIKOTES_ID = r.PERTANYAAN_PSIKOTES_ID
                JOIN HRS_TES_PSIKOLOGI t ON t.TES_PSIKOLOGI_ID = q.TES_PSIKOLOGI_ID
                WHERE r.KANDIDAT_ID = :candidate_id
                  ' . $result_application_filter . '
                  AND UPPER(NVL(q.JENIS_PERTANYAAN, \'MULTIPLE_CHOICE\')) <> \'PAIRED\'
                  AND UPPER(t.JUDUL) NOT LIKE \'%DISC%\'
                  AND UPPER(t.JUDUL) NOT LIKE \'%PAPI%\'
                  AND UPPER(t.JUDUL) NOT LIKE \'%WPA%\'
                  AND UPPER(t.JUDUL) NOT LIKE \'%WBA%\'
                  AND UPPER(t.JUDUL) NOT LIKE \'%KOSTICK%\'',
                $response_parameters
            );
            if ( ! empty( $response_stats[0]['total_resp'] ) && (int) $response_stats[0]['total_resp'] > 0 ) {
                $total_answered = (int) $response_stats[0]['total_resp'];
                $total_correct = (int) $response_stats[0]['correct_cnt'];
                $total_wrong = (int) $response_stats[0]['wrong_cnt'];
                $score_total = (float) $response_stats[0]['sum_score'];
                $has_db_responses = true;
            }
        } catch ( Throwable $e ) {
            // Non-blocking
        }

        // 2. Query rincian hasil subtes (IQ & Pauli) langsung dari HRS_HASIL_TES_PSIKOLOGI & HRS_RESPON_PSIKOTES
        $iq_correct = 0;
        $iq_answered = 0;
        $score_pauli = '';
        $has_hasil_test = false;

        try {
            $result_application_join = null !== $application_id ? ' AND h.LAMARAN_ID = :application_id' : '';
            $subtest_parameters = [ 'candidate_id' => $kandidat_id, 'candidate_id2' => $kandidat_id ];
            if ( null !== $application_id ) {
                $subtest_parameters['application_id'] = $application_id;
            }
            $sub_rows = $this->fetch_all(
                'SELECT t.TES_PSIKOLOGI_ID, t.JUDUL, NVL(h.NILAI, 0) as "nilai",
                       COUNT(r.RESPON_PSIKOTES_ID) as "jawab",
                       NVL(SUM(CASE WHEN r.NILAI_DIPEROLEH > 0 THEN 1 ELSE 0 END), 0) as "benar"
                FROM HRS_TES_PSIKOLOGI t
                JOIN HRS_HASIL_TES_PSIKOLOGI h ON h.TES_PSIKOLOGI_ID = t.TES_PSIKOLOGI_ID AND h.KANDIDAT_ID = :candidate_id' . $result_application_join . '
                LEFT JOIN HRS_RESPON_PSIKOTES r ON r.HASIL_TES_PSIKOLOGI_ID = h.HASIL_TES_PSIKOLOGI AND r.KANDIDAT_ID = :candidate_id2
                GROUP BY t.TES_PSIKOLOGI_ID, t.JUDUL, h.NILAI',
                $subtest_parameters
            );
            if ( ! empty( $sub_rows ) ) {
                $has_hasil_test = true;
                foreach ( $sub_rows as $sr ) {
                    $tid = (int) ( $sr['TES_PSIKOLOGI_ID'] ?? $sr['tes_psikologi_id'] ?? 0 );
                    $judul_upper = strtoupper( (string) ( $sr['JUDUL'] ?? $sr['judul'] ?? '' ) );
                    $b = (int) ( $sr['benar'] ?? $sr['BENAR'] ?? 0 );
                    $j = (int) ( $sr['jawab'] ?? $sr['JAWAB'] ?? 0 );
                    $sc = (float) ( $sr['nilai'] ?? $sr['NILAI'] ?? 0 );
                    $is_iq_subtest = in_array( $tid, [ 3, 4, 5, 6 ], true )
                        || ( false !== strpos( $judul_upper, 'BERHITUNG' )
                            || false !== strpos( $judul_upper, 'GABUNGAN' )
                            || false !== strpos( $judul_upper, 'HUBUNGAN' )
                            || false !== strpos( $judul_upper, 'ABSTRAKSI' )
                            || false !== strpos( $judul_upper, 'TIKI' )
                            || false !== strpos( $judul_upper, 'IQ' ) );
                    if ( 21 === $tid || false !== strpos( $judul_upper, 'PAULI' ) ) {
                        $score_pauli = "{$sc} (Benar: {$b})";
                    } elseif ( $is_iq_subtest ) {
                        $iq_correct += $b;
                        $iq_answered += max( 1, $j );
                    }
                }
            }
        } catch ( Throwable $e ) {
            // Non-blocking
        }

        // 3. Count active scored subtests; each IQ subtest presents one question per session.
        $total_questions = 0;
        try {
            $bank_stmt = $this->fetch_all(
                'SELECT COUNT(DISTINCT t.TES_PSIKOLOGI_ID) AS "bank_q"
                FROM HRS_PERTANYAAN_PSIKOTES q
                JOIN HRS_TES_PSIKOLOGI t ON t.TES_PSIKOLOGI_ID = q.TES_PSIKOLOGI_ID
                WHERE NVL(q.IS_ACTIVE, 1) = 1
                  AND NVL(t.IS_ACTIVE, 1) = 1
                  AND UPPER(NVL(q.JENIS_PERTANYAAN, \'MULTIPLE_CHOICE\')) <> \'PAIRED\'
                  AND UPPER(t.JUDUL) NOT LIKE \'%DISC%\'
                  AND UPPER(t.JUDUL) NOT LIKE \'%PAPI%\'
                  AND UPPER(t.JUDUL) NOT LIKE \'%PAULI%\''
            );
            $total_questions = (int) ( $bank_stmt[0]['bank_q'] ?? 0 );
        } catch ( Throwable $e ) {
            // Non-blocking
        }
        $total_questions = max( $total_questions, $total_answered );

        $has_online_test = $has_db_responses || $has_hasil_test;
        $has_offline_test = ! empty( $offline_data['score_total'] ) || ! empty( $offline_data['is_offline'] );

        // Jika tidak ada tes online tapi ada tes offline
        if ( ! $has_db_responses && $has_offline_test ) {
            return [
                'has_data'        => true,
                'total_score'     => (float) ( $offline_data['score_total'] ?? 0 ),
                'total_correct'   => 0,
                'total_wrong'     => 0,
                'total_answered'  => 0,
                'total_questions' => $total_questions,
                'accuracy'        => 0,
                'score_iq'        => (int) ( $offline_data['score_iq'] ?? 0 ),
                'score_pauli'     => (string) ( $offline_data['score_pauli'] ?? '' ),
                'score_disc'      => (string) ( $offline_data['score_disc'] ?? '' ),
                'score_papi'      => (string) ( $offline_data['score_papi'] ?? '' ),
                'disc_type'       => (string) ( $offline_data['score_disc'] ?? '' ),
                'recommendation'  => (string) ( $offline_data['recommendation'] ?? 'Belum Dinilai' ),
                'is_offline'      => true,
            ];
        }

        // Jika tidak ada tes sama sekali
        if ( ! $has_online_test ) {
            return [
                'has_data'        => false,
                'total_score'     => 0,
                'total_correct'   => 0,
                'total_wrong'     => 0,
                'total_answered'  => 0,
                'total_questions' => $total_questions,
                'accuracy'        => 0,
                'score_iq'        => 0,
                'score_pauli'     => '',
                'score_disc'      => '',
                'score_papi'      => '',
                'disc_type'       => '',
                'recommendation'  => 'Belum Mengikuti Tes',
                'is_offline'      => false,
            ];
        }

        // Hitung akurasi pengerjaan kandidat
        $accuracy = $total_answered > 0 ? (int) round( ( $total_correct / max( 1, $total_answered ) ) * 100 ) : 0;

        // Estimasi IQ berdasarkan subtes kognitif IQ (atau akurasi total)
        $iq_acc = $iq_answered > 0 ? ( ( $iq_correct / max( 1, $iq_answered ) ) * 100 ) : $accuracy;
        $score_iq = (int) round( 80 + ( $iq_acc * 0.55 ) );

        $recommendation = 'Tidak Disarankan';
        if ( $score_total >= 75 || $accuracy >= 75 ) {
            $recommendation = 'Disarankan';
        } elseif ( $score_total >= 60 || $accuracy >= 60 ) {
            $recommendation = 'Dipertimbangkan';
        }

        $score_disc = '';
        $disc_type = '';
        $score_papi = '';
        if ( class_exists( 'Recruitment_Psychotest_Scoring_Service' ) || file_exists( __DIR__ . '/../services/class-psychotest-scoring-service.php' ) ) {
            require_once __DIR__ . '/../services/class-psychotest-scoring-service.php';
            $personality = $this->get_candidate_personality_responses( $kandidat_id, $application_id );
            $scorer = new Recruitment_Psychotest_Scoring_Service();
            if ( ! empty( $personality['disc']['responses'] ) ) {
                $disc_eval = $scorer->evaluate_disc( $personality['disc']['responses'], (string) ( $profile['name'] ?? 'Kandidat' ) );
                if ( ! empty( $disc_eval['has_data'] ) ) {
                    $disc_type = (string) $disc_eval['type_label'];
                    $score_disc = $disc_type;
                }
            }
            if ( ! empty( $personality['papi']['responses'] ) ) {
                $papi_eval = $scorer->evaluate_papi( $personality['papi']['responses'] );
                if ( ! empty( $papi_eval['has_data'] ) ) {
                    $score_papi = (string) $papi_eval['summary_text'];
                }
            }
        }

        return [
            'has_data'        => true,
            'total_score'     => $score_total,
            'total_correct'   => $total_correct,
            'total_wrong'     => $total_wrong,
            'total_answered'  => $total_answered,
            'total_questions' => $total_questions,
            'accuracy'        => $accuracy,
            'score_iq'        => $score_iq,
            'score_pauli'     => $score_pauli,
            'score_disc'      => $score_disc,
            'score_papi'      => $score_papi,
            'disc_type'       => $disc_type,
            'recommendation'  => $recommendation,
            'is_offline'      => false,
        ];
    }

    /**
     * Save synchronized online psychotest summary to candidate profile and application record.
     *
     * @param int $candidate_id
     * @param array<string, mixed> $summary
     * @return array{success: bool, error?: string}
     */
    public function save_online_psychotest_summary( int $candidate_id, int $application_id, array $summary ): array {
        $kandidat_id = $this->resolve_kandidat_id( $candidate_id );
        if ( $kandidat_id <= 0 || $application_id < 1 ) {
            return [ 'success' => false, 'error' => 'Kandidat tidak ditemukan.' ];
        }
        $application = $this->get_admin_application_profile( (string) $application_id );
        if ( $this->has_error() ) {
            return [ 'success' => false, 'error' => 'Lamaran tidak dapat diverifikasi.' ];
        }
        if ( ! is_array( $application ) || $kandidat_id !== absint( $application['application']['candidate_id'] ?? 0 ) ) {
            return [ 'success' => false, 'error' => 'Lamaran tidak sesuai dengan kandidat.' ];
        }

        $connection = null;
        try {
            $connection = $this->get_connection();
            $connection->beginTransaction();

            $score_total = (float) ( $summary['total_score'] ?? 0 );
            $det_stmt = $connection->prepare( 'SELECT DATA_PROFIL FROM HRS_PROFIL_KANDIDAT_DETAIL WHERE KANDIDAT_ID = :candidate_id' );
            $det_stmt->execute( [ 'candidate_id' => $kandidat_id ] );
            $raw_prof = $det_stmt->fetchColumn();
            $prof_details = '' !== $raw_prof && false !== $raw_prof ? $this->decode_applicant_profile_details( $raw_prof ) : [];

            $prof_details['online_psychotest_by_application'] = is_array( $prof_details['online_psychotest_by_application'] ?? null )
                ? $prof_details['online_psychotest_by_application']
                : [];
            $prof_details['online_psychotest_by_application'][ (string) $application_id ] = array_merge(
                is_array( $prof_details['online_psychotest_by_application'][ (string) $application_id ] ?? null )
                    ? $prof_details['online_psychotest_by_application'][ (string) $application_id ]
                    : [],
                [
                    'score_total'      => $score_total,
                    'total_questions'  => (int) ( $summary['total_questions'] ?? 0 ),
                    'total_correct'    => (int) ( $summary['total_correct'] ?? 0 ),
                    'total_wrong'      => (int) ( $summary['total_wrong'] ?? 0 ),
                    'accuracy'         => (float) ( $summary['accuracy'] ?? 0 ),
                    'score_iq'         => (string) ( $summary['score_iq'] ?? '' ),
                    'score_pauli'      => (string) ( $summary['score_pauli'] ?? '' ),
                    'score_disc'       => (string) ( $summary['score_disc'] ?? '' ),
                    'score_papi'       => (string) ( $summary['score_papi'] ?? '' ),
                    'disc_type'        => (string) ( $summary['disc_type'] ?? '' ),
                    'recommendation'   => (string) ( $summary['recommendation'] ?? 'Disarankan' ),
                    'completed_at'     => current_time( 'mysql' ),
                ],
                $summary
            );

            $this->save_applicant_profile_details( $connection, $kandidat_id, $prof_details );

            try {
                $upd_lamaran = $connection->prepare(
                    'UPDATE HRS_LAMARAN SET NILAI_PSIKOTES = :score WHERE LAMARAN_ID = :application_id'
                );
                $upd_lamaran->execute( [ 'score' => (string) round( $score_total ), 'application_id' => $application_id ] );
            } catch ( Throwable $e ) {
                // Column might not exist or already set
            }

            $connection->commit();
            return [ 'success' => true ];
        } catch ( Throwable $t ) {
            if ( $connection && $connection->inTransaction() ) {
                $connection->rollBack();
            }
            $this->log_error( 'Gagal menyimpan ringkasan online psychotest', $t );
            return [ 'success' => false, 'error' => $t->getMessage() ];
        }
    }

    /**
     * Get subtest breakdown for psychotest report.
     *
     * @param int $candidate_id
     * @return array<int, array<string, mixed>>
     */
    public function get_candidate_psychotest_subtests( int $candidate_id, ?int $application_id = null ): array {
        $kandidat_id = $this->resolve_kandidat_id( $candidate_id );
        $default_subtests = [
            [
                'name' => 'Berhitung Angka',
                'aspect' => 'Kecepatan, akurasi, dan ketangkasan berhitung praktis.',
                'sub_name' => 'Quantitative Reasoning',
                'correct' => 0,
                'total' => 25,
                'taraf' => 'Perlu Pengembangan',
            ],
            [
                'name' => 'Gabungan Bagian',
                'aspect' => 'Daya sintesis-analisis ruang dan persepsi visual.',
                'sub_name' => 'Spatial Ability',
                'correct' => 0,
                'total' => 20,
                'taraf' => 'Perlu Pengembangan',
            ],
            [
                'name' => 'Hubungan Kata',
                'aspect' => 'Penilaian realitas, kelancaran verbal, dan pengertian bahasa.',
                'sub_name' => 'Verbal Analogy',
                'correct' => 0,
                'total' => 20,
                'taraf' => 'Perlu Pengembangan',
            ],
            [
                'name' => 'Abstraksi Nonverbal',
                'aspect' => 'Penalaran induktif dan identifikasi pola aturan abstrak.',
                'sub_name' => 'Inductive Reasoning',
                'correct' => 0,
                'total' => 20,
                'taraf' => 'Perlu Pengembangan',
            ],
        ];

        if ( $kandidat_id <= 0 ) {
            return $default_subtests;
        }

        try {
            $application_filter = null !== $application_id ? ' AND h1.LAMARAN_ID = :application_id' : '';
            $parameters = [ 'kandidat_id' => $kandidat_id ];
            if ( null !== $application_id ) {
                $parameters['application_id'] = $application_id;
            }
            $sql = '
                SELECT 
                    t.TES_PSIKOLOGI_ID,
                    t.JUDUL,
                    t.URUTAN_TAMPILAN,
                    t.JUMLAH_SOAL,
                    NVL(h.NILAI, 0) as NILAI,
                    COUNT(r.RESPON_PSIKOTES_ID) as TOTAL_JAWAB,
                    NVL(SUM(CASE WHEN r.NILAI_DIPEROLEH > 0 THEN 1 ELSE 0 END), 0) as BENAR,
                    NVL(SUM(CASE WHEN r.NILAI_DIPEROLEH <= 0 THEN 1 ELSE 0 END), 0) as SALAH
                FROM HRS_TES_PSIKOLOGI t
                LEFT JOIN (
                    SELECT * FROM (
                        SELECT h1.*, ROW_NUMBER() OVER (PARTITION BY h1.TES_PSIKOLOGI_ID ORDER BY h1.HASIL_TES_PSIKOLOGI DESC) as rn
                        FROM HRS_HASIL_TES_PSIKOLOGI h1
                        WHERE h1.KANDIDAT_ID = :kandidat_id' . $application_filter . '
                    ) WHERE rn = 1
                ) h ON t.TES_PSIKOLOGI_ID = h.TES_PSIKOLOGI_ID
                LEFT JOIN HRS_RESPON_PSIKOTES r ON h.HASIL_TES_PSIKOLOGI = r.HASIL_TES_PSIKOLOGI_ID
                WHERE t.TES_PSIKOLOGI_ID IN (3, 4, 5, 6)
                GROUP BY t.TES_PSIKOLOGI_ID, t.JUDUL, t.URUTAN_TAMPILAN, t.JUMLAH_SOAL, h.NILAI, h.HASIL_TES_PSIKOLOGI
                ORDER BY t.URUTAN_TAMPILAN ASC
            ';
            $rows = $this->fetch_all( $sql, $parameters );
            if ( ! empty( $rows ) ) {
                $subtests = [];
                $aspects = [
                    1 => [ 'name' => 'Berhitung Angka', 'aspect' => 'Kecepatan, akurasi, dan ketangkasan berhitung praktis.', 'sub' => 'Quantitative Reasoning' ],
                    2 => [ 'name' => 'Gabungan Bagian', 'aspect' => 'Daya sintesis-analisis ruang dan persepsi visual.', 'sub' => 'Spatial Ability' ],
                    3 => [ 'name' => 'Hubungan Kata', 'aspect' => 'Penilaian realitas, kelancaran verbal, dan pengertian bahasa.', 'sub' => 'Verbal Analogy' ],
                    4 => [ 'name' => 'Abstraksi Nonverbal', 'aspect' => 'Penalaran induktif dan identifikasi pola aturan abstrak.', 'sub' => 'Inductive Reasoning' ],
                ];
                foreach ( $rows as $row ) {
                    $order = (int) ( $row['URUTAN_TAMPILAN'] ?? $row['urutan_tampilan'] ?? 1 );
                    $correct = (int) ( $row['BENAR'] ?? $row['benar'] ?? 0 );
                    $total = (int) ( $row['JUMLAH_SOAL'] ?? $row['jumlah_soal'] ?? 0 );
                    if ( $total <= 0 ) {
                        $total = (int) ( $row['TOTAL_JAWAB'] ?? $row['total_jawab'] ?? 1 );
                    }
                    $pct = $total > 0 ? ( $correct / $total ) * 100 : 0;
                    $taraf = $pct >= 75 ? 'Tinggi' : ( $pct >= 50 ? 'Sedang' : ( $pct >= 25 ? 'Cukup' : 'Perlu Pengembangan' ) );
                    $info = $aspects[ $order ] ?? [
                        'name' => (string) ( $row['JUDUL'] ?? $row['judul'] ?? 'Subtes ' . $order ),
                        'aspect' => 'Evaluasi kemampuan kognitif.',
                        'sub' => 'Cognitive Test',
                    ];
                    $subtests[] = [
                        'name' => $info['name'],
                        'aspect' => $info['aspect'],
                        'sub_name' => $info['sub'],
                        'correct' => $correct,
                        'total' => max( 1, $total ),
                        'taraf' => $taraf,
                    ];
                }
                if ( ! empty( $subtests ) ) {
                    return $subtests;
                }
            }
        } catch ( Throwable $t ) {
            // Fallback
        }

        return $default_subtests;
    }

    /**
     * Fetch candidate DISC and PAPI Kostick responses from Oracle.
     *
     * @param int $candidate_id
     * @return array{disc: array{completed_at: string, responses: array<int, array<string, mixed>>}, papi: array{completed_at: string, responses: array<int, array<string, mixed>>}}
     */
    public function get_candidate_personality_responses( int $candidate_id, ?int $application_id = null ): array {
        $empty = [
            'disc' => [ 'completed_at' => '', 'responses' => [] ],
            'papi' => [ 'completed_at' => '', 'responses' => [] ],
        ];
        $kandidat_id = $this->resolve_kandidat_id( $candidate_id );
        if ( $kandidat_id <= 0 ) {
            return $empty;
        }

        try {
            $application_filter = null !== $application_id ? ' AND h.LAMARAN_ID = :application_id' : '';
            $parameters = [ 'kandidat_id' => $kandidat_id ];
            if ( null !== $application_id ) {
                $parameters['application_id'] = $application_id;
            }
            $rows = $this->fetch_all(
                'SELECT UPPER(t.JUDUL) AS "test_title",
                        q.DISPLAY_ORDER AS "display_order",
                        r.TEKS_JAWABAN AS "answer",
                        TO_CHAR(NVL(h.DIKUMPULKAN_PADA, r.DIJAWAB_PADA), \'DD-MM-YYYY HH24:MI:SS\') AS "completed_at"
                 FROM HRS_RESPON_PSIKOTES r
                 JOIN HRS_PERTANYAAN_PSIKOTES q ON q.PEERTANYAAN_PSIKOTES_ID = r.PERTANYAAN_PSIKOTES_ID
                 JOIN HRS_TES_PSIKOLOGI t ON t.TES_PSIKOLOGI_ID = q.TES_PSIKOLOGI_ID
                 LEFT JOIN HRS_HASIL_TES_PSIKOLOGI h ON h.HASIL_TES_PSIKOLOGI = r.HASIL_TES_PSIKOLOGI_ID
                 WHERE r.KANDIDAT_ID = :kandidat_id
                   AND (
                       UPPER(t.JUDUL) LIKE \'%DISC%\'
                       OR UPPER(t.JUDUL) LIKE \'%WPA%\'
                       OR UPPER(t.JUDUL) LIKE \'%PAPI%\'
                       OR UPPER(t.JUDUL) LIKE \'%WBA%\'
                       OR UPPER(t.JUDUL) LIKE \'%KOSTICK%\'
                   )' . $application_filter . '
                 ORDER BY q.DISPLAY_ORDER ASC, r.RESPON_PSIKOTES_ID DESC',
                $parameters
            );
            $seen = [ 'disc' => [], 'papi' => [] ];
            foreach ( $rows as $row ) {
                $title = (string) ( $row['test_title'] ?? '' );
                $key = ( false !== strpos( $title, 'DISC' ) || false !== strpos( $title, 'WPA' ) )
                    ? 'disc'
                    : ( ( false !== strpos( $title, 'PAPI' ) || false !== strpos( $title, 'WBA' ) || false !== strpos( $title, 'KOSTICK' ) ) ? 'papi' : '' );
                if ( '' === $key ) {
                    continue;
                }
                $order = (int) ( $row['display_order'] ?? 0 );
                if ( $order > 0 && isset( $seen[ $key ][ $order ] ) ) {
                    continue;
                }
                if ( $order > 0 ) {
                    $seen[ $key ][ $order ] = true;
                }
                if ( '' === $empty[ $key ]['completed_at'] && ! empty( $row['completed_at'] ) ) {
                    $empty[ $key ]['completed_at'] = (string) $row['completed_at'];
                }
                $empty[ $key ]['responses'][] = [
                    'display_order' => $order,
                    'answer'        => (string) ( $row['answer'] ?? '' ),
                ];
            }
        } catch ( Throwable $t ) {
            // Non-blocking fallback
        }

        return $empty;
    }

    /**
     * Get candidate Pauli column responses from database for HR scoring and PDF chart.
     *
     * @param int $candidate_id
     * @return array{completed_at: string, columns: array<int, array<string, mixed>>}
     */
    public function get_candidate_pauli_responses( int $candidate_id, ?int $application_id = null ): array {
        $result = [
            'completed_at' => '',
            'columns'      => [],
        ];
        $kandidat_id = $this->resolve_kandidat_id( $candidate_id );
        if ( $kandidat_id <= 0 ) {
            return $result;
        }

        try {
            $application_filter = null !== $application_id ? ' AND h.LAMARAN_ID = :application_id' : '';
            $parameters = [ 'kandidat_id' => $kandidat_id ];
            if ( null !== $application_id ) {
                $parameters['application_id'] = $application_id;
            }
            $rows = $this->fetch_all(
                'SELECT q.DISPLAY_ORDER AS "display_order",
                        r.TEKS_JAWABAN AS "answer_json",
                        NVL(r.NILAI_DIPEROLEH, 0) AS "score",
                        TO_CHAR(NVL(h.DIKUMPULKAN_PADA, r.DIJAWAB_PADA), \'DD-MM-YYYY HH24:MI:SS\') AS "completed_at"
                 FROM HRS_RESPON_PSIKOTES r
                 JOIN HRS_PERTANYAAN_PSIKOTES q ON q.PEERTANYAAN_PSIKOTES_ID = r.PERTANYAAN_PSIKOTES_ID
                 JOIN HRS_TES_PSIKOLOGI t ON t.TES_PSIKOLOGI_ID = q.TES_PSIKOLOGI_ID
                 LEFT JOIN HRS_HASIL_TES_PSIKOLOGI h ON h.HASIL_TES_PSIKOLOGI = r.HASIL_TES_PSIKOLOGI_ID
                 WHERE r.KANDIDAT_ID = :kandidat_id
                   AND ( t.TES_PSIKOLOGI_ID = 21 OR UPPER(t.JUDUL) LIKE \'%PAULI%\' )' . $application_filter . '
                 ORDER BY q.DISPLAY_ORDER ASC, r.RESPON_PSIKOTES_ID DESC',
                $parameters
            );

            $seen_orders = [];
            foreach ( $rows as $row ) {
                $order = (int) ( $row['display_order'] ?? 0 );
                if ( $order > 0 && isset( $seen_orders[ $order ] ) ) {
                    continue;
                }
                if ( $order > 0 ) {
                    $seen_orders[ $order ] = true;
                }
                if ( '' === $result['completed_at'] && ! empty( $row['completed_at'] ) ) {
                    $result['completed_at'] = (string) $row['completed_at'];
                }

                $decoded = json_decode( (string) ( $row['answer_json'] ?? '' ), true );
                $total_answered = 0;
                $total_wrong = 0;
                $total_correct = (int) round( (float) ( $row['score'] ?? 0 ) );

                if ( is_array( $decoded ) ) {
                    if ( 'pauli-v2' === ( $decoded['format'] ?? '' ) && ! empty( $decoded['numbers'] ) && ! empty( $decoded['answers'] ) ) {
                        $nums_raw = base64_decode( (string) $decoded['numbers'], true );
                        $ans_raw  = base64_decode( (string) $decoded['answers'], true );
                        if ( false !== $nums_raw && false !== $ans_raw ) {
                            $nums = array_values( unpack( 'C*', $nums_raw ) ?: [] );
                            $ans  = array_values( unpack( 'C*', $ans_raw ) ?: [] );
                            $count = min( count( $ans ), max( 0, count( $nums ) - 1 ) );
                            $recomputed_correct = 0;
                            for ( $i = 0; $i < $count; $i++ ) {
                                if ( 255 !== $ans[ $i ] ) {
                                    $total_answered++;
                                    $expected = $nums[ $i ] + $nums[ $i + 1 ];
                                    if ( $ans[ $i ] === $expected || $ans[ $i ] === ( $expected % 10 ) ) {
                                        $recomputed_correct++;
                                    } else {
                                        $total_wrong++;
                                    }
                                }
                            }
                            if ( $total_answered > 0 ) {
                                $total_correct = $recomputed_correct;
                            }
                        }
                    } elseif ( isset( $decoded['answers'] ) && is_string( $decoded['answers'] ) ) {
                        $ans_str = $decoded['answers'];
                        $nums    = is_array( $decoded['numbers'] ?? null ) ? array_values( $decoded['numbers'] ) : [];
                        $response_metrics = self::calculate_legacy_pauli_response_metrics(
                            $ans_str,
                            $nums,
                            $total_correct
                        );
                        $total_answered = $response_metrics['total_answered'];
                        $total_correct = $response_metrics['total_correct'];
                        $total_wrong = $response_metrics['total_wrong'];
                    }
                }

                $result['columns'][] = [
                    'column'         => $order > 0 ? $order : ( count( $result['columns'] ) + 1 ),
                    'period_seconds' => is_array( $decoded ) ? absint( $decoded['period_seconds'] ?? 0 ) : 0,
                    'total_answered' => $total_answered,
                    'total_correct'  => $total_correct,
                    'total_wrong'    => $total_wrong,
                    'corrections_known' => is_array( $decoded )
                        && 2 === absint( $decoded['correction_version'] ?? 0 )
                        && true === ( $decoded['corrections_known'] ?? false ),
                    'corrected_count' => is_array( $decoded ) && 2 === absint( $decoded['correction_version'] ?? 0 )
                        ? absint( $decoded['correction_count'] ?? 0 )
                        : 0,
                    'score'          => (float) ( $row['score'] ?? $total_correct ),
                ];
            }
        } catch ( Throwable $t ) {
            // Non-blocking fallback
        }

        return $result;
    }

    /**
     * Get proctor images and activity logs for one application from database.
     *
     * @param int $candidate_id
     * @param int $application_id
     * @return array<string, mixed>
     */
    public function get_candidate_proctor_details( int $candidate_id, int $application_id ): array {
        $kandidat_id = $this->resolve_kandidat_id( $candidate_id );
        $upload_dir = defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR . '/uploads/daw-applicant-private' : '';

        $identity_photo_src = '';
        $snapshots = [];
        $activity_logs = [];

        if ( $kandidat_id <= 0 || $application_id <= 0 ) {
            return [
                'identity_photo_src' => '',
                'proctoring_snaps' => [],
                'activity_logs' => [],
            ];
        }

        try {
            // 1. Identity photo
            $sql_id = '
                SELECT e.FILE_KEY, e.EVENT_AT 
                FROM HRS_PSY_PROCTOR_EVENTS e
                JOIN HRS_PSY_PROCTOR_SESSIONS s ON e.SESSION_ID = s.SESSION_ID
                WHERE s.KANDIDAT_ID = :cid AND s.APPLICATION_ID = :application_id
                  AND e.EVENT_TYPE = \'IDENTITY_CAPTURE\' AND e.FILE_KEY IS NOT NULL
                ORDER BY e.EVENT_ID DESC
            ';
            $id_rows = $this->fetch_all( $sql_id, [ 'cid' => $kandidat_id, 'application_id' => $application_id ] );
            foreach ( $id_rows as $id_row ) {
                $fk = (string) ( $id_row['FILE_KEY'] ?? $id_row['file_key'] ?? '' );
                if ( '' !== $fk && file_exists( $upload_dir . '/' . $fk ) ) {
                    $identity_photo_src = 'data:image/jpeg;base64,' . base64_encode( (string) file_get_contents( $upload_dir . '/' . $fk ) );
                    break;
                }
            }

            // 2. Proctor snapshots
            $sql_snaps = '
                SELECT e.FILE_KEY, e.EVENT_AT, e.EVENT_TYPE 
                FROM HRS_PSY_PROCTOR_EVENTS e
                JOIN HRS_PSY_PROCTOR_SESSIONS s ON e.SESSION_ID = s.SESSION_ID
                WHERE s.KANDIDAT_ID = :cid AND s.APPLICATION_ID = :application_id
                  AND e.EVENT_TYPE != \'IDENTITY_CAPTURE\' AND e.FILE_KEY IS NOT NULL
                ORDER BY e.EVENT_ID DESC
            ';
            $snap_rows = $this->fetch_all( $sql_snaps, [ 'cid' => $kandidat_id, 'application_id' => $application_id ] );
            foreach ( $snap_rows as $s_row ) {
                $fk = (string) ( $s_row['FILE_KEY'] ?? $s_row['file_key'] ?? '' );
                if ( '' !== $fk && file_exists( $upload_dir . '/' . $fk ) ) {
                    $raw_time = (string) ( $s_row['EVENT_AT'] ?? $s_row['event_at'] ?? '' );
                    $formatted_time = '' !== $raw_time ? date( 'H:i:s', strtotime( $raw_time ) ) : '00:00:00';
                    $type_raw = (string) ( $s_row['EVENT_TYPE'] ?? $s_row['event_type'] ?? 'SNAPSHOT' );
                    $type_label = str_replace( '_', ' ', $type_raw );
                    $snapshots[] = [
                        'src' => 'data:image/jpeg;base64,' . base64_encode( (string) file_get_contents( $upload_dir . '/' . $fk ) ),
                        'time' => $formatted_time,
                        'label' => ucwords( strtolower( $type_label ) ),
                    ];
                    if ( count( $snapshots ) >= 4 ) {
                        break;
                    }
                }
            }

            // 3. Activity logs
            $sql_logs = '
                SELECT 
                    e.EVENT_ID,
                    e.EVENT_TYPE,
                    e.EVENT_AT,
                    e.CLIENT_IP,
                    e.CLIENT_USER_AGENT,
                    e.ASSESSMENT_STAGE
                FROM HRS_PSY_PROCTOR_EVENTS e
                JOIN HRS_PSY_PROCTOR_SESSIONS s ON e.SESSION_ID = s.SESSION_ID
                WHERE s.KANDIDAT_ID = :cid AND s.APPLICATION_ID = :application_id
                  AND e.EVENT_TYPE NOT IN (\'IMAGE_ACCESS\', \'REPORT_DOWNLOAD\')
                ORDER BY e.EVENT_ID ASC
            ';
            $log_rows = $this->fetch_all( $sql_logs, [ 'cid' => $kandidat_id, 'application_id' => $application_id ] );
            $event_descriptions = [
                'IDENTITY_CAPTURE' => 'Pengambilan foto identitas & wajah (Selfie KTP) pada tahap pra-tes.',
                'TAB_HIDDEN' => 'Peringatan pengawasan: Tab lembar ujian kehilangan fokus atau diminimalkan.',
                'TAB_VISIBLE' => 'Peserta kembali aktif pada jendela lembar ujian.',
                'FACE_NOT_DETECTED' => 'Peringatan AI Proctor: Wajah peserta tidak terdeteksi di depan kamera.',
                'MULTIPLE_FACES' => 'Peringatan AI Proctor: Terdeteksi lebih dari satu wajah di area kamera.',
                'CAMERA_STOPPED' => 'Peringatan pengawasan: Stream kamera peserta sempat terputus.',
                'MICROPHONE_AVAILABLE' => 'Pemeriksaan sistem: Perangkat audio mikrofon terdeteksi aktif.',
            ];

            foreach ( $log_rows as $lr ) {
                $ev_type = (string) ( $lr['EVENT_TYPE'] ?? $lr['event_type'] ?? '' );
                $raw_at = (string) ( $lr['EVENT_AT'] ?? $lr['event_at'] ?? '' );
                $ts = ! empty( $raw_at ) ? strtotime( $raw_at ) : time();
                $date_str = date( 'Y-m-d', $ts );
                $time_str = date( 'H:i:s', $ts );
                $ip = (string) ( $lr['CLIENT_IP'] ?? $lr['client_ip'] ?? '' );
                if ( '' === $ip ) {
                    $ip = '127.0.0.1';
                }
                $ua = (string) ( $lr['CLIENT_USER_AGENT'] ?? $lr['client_user_agent'] ?? '' );
                $browser = 'Chrome / Web Browser';
                if ( false !== stripos( $ua, 'Firefox' ) ) {
                    $browser = 'Mozilla Firefox';
                } elseif ( false !== stripos( $ua, 'Edg' ) ) {
                    $browser = 'Microsoft Edge';
                } elseif ( false !== stripos( $ua, 'Chrome' ) ) {
                    $browser = 'Google Chrome';
                } elseif ( false !== stripos( $ua, 'Safari' ) ) {
                    $browser = 'Apple Safari';
                }

                $desc = $event_descriptions[ $ev_type ] ?? ( 'Event pengawasan: ' . str_replace( '_', ' ', $ev_type ) );
                $type_tag = in_array( $ev_type, [ 'TAB_HIDDEN', 'FACE_NOT_DETECTED', 'MULTIPLE_FACES', 'CAMERA_STOPPED' ], true )
                    ? 'security'
                    : ( 'IDENTITY_CAPTURE' === $ev_type ? 'verification' : 'system' );

                $activity_logs[] = [
                    'date' => $date_str,
                    'time' => $time_str,
                    'browser' => $browser,
                    'ip' => $ip,
                    'activity' => $desc,
                    'type' => $type_tag,
                ];
            }
        } catch ( Throwable $t ) {
            // Fallback
        }

        return [
            'identity_photo_src' => $identity_photo_src,
            'proctoring_snaps' => $snapshots,
            'activity_logs' => $activity_logs,
        ];
    }
}