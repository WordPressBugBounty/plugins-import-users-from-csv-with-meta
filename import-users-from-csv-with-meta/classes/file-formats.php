<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACUI_File_Formats{
    private static $converted = array();

    function hooks(){
        add_filter( 'acui_allowed_upload_extensions', array( $this, 'add_extensions' ), 5 );
        add_filter( 'acui_import_file_path', array( $this, 'convert_file' ), 5 );
        add_filter( 'acui_export_formats', array( $this, 'add_export_formats' ), 5 );
        add_filter( 'acui_export_convert_file', array( 'ACUI_File_Formats_Writer', 'convert' ), 20, 4 );
    }

    static function get_extensions(){
        return array( 'xlsx', 'ods', 'xml' );
    }

    static function get_format_tags( $extensions ){
        $order = array( 'xlsx', 'csv', 'ods', 'xml' );
        $tags = array();

        foreach( array_merge( array_intersect( $order, $extensions ), array_diff( $extensions, $order ) ) as $extension )
            $tags[ $extension ] = $extension === 'xlsx' ? 'Excel (XLSX)' : strtoupper( $extension );

        return $tags;
    }

    static function csv_to_xlsx( $csv ){
        $path = ACUI_Private_Files::get_path( 'acui-example-' . get_current_user_id() . '-' . ACUI_Private_Files::random_token() . '.csv' );
        $content = false;

        if( @file_put_contents( $path, $csv ) !== false ){
            $converted = ACUI_File_Formats_Writer::convert( false, $path, 'xlsx', null );

            if( is_array( $converted ) ){
                $content = file_get_contents( $converted['path'] );
                @unlink( $converted['path'] );
            }
        }

        @unlink( $path );

        return $content;
    }

    function add_extensions( $extensions ){
        return array_values( array_unique( array_merge( (array) $extensions, self::get_extensions() ) ) );
    }

    function add_export_formats( $formats ){
        $available = array();

        if( class_exists( 'ZipArchive' ) ){
            $available['xlsx'] = __( 'Excel (XLSX)', 'import-users-from-csv-with-meta' );
            $available['ods'] = __( 'OpenDocument Spreadsheet (ODS)', 'import-users-from-csv-with-meta' );
        }

        if( class_exists( 'XMLWriter' ) )
            $available['xml'] = 'XML';

        return array_merge( (array) $formats, $available );
    }

    static function get_extension( $path ){
        return strtolower( pathinfo( (string) $path, PATHINFO_EXTENSION ) );
    }

    static function is_not_csv( $extension ){
        return in_array( strtolower( (string) $extension ), array( 'xlsx', 'xls', 'ods', 'odf', 'xml' ), true );
    }

    static function invalid_type_message( $extension ){
        if( strtolower( (string) $extension ) === 'xls' )
            return __( 'XLS is the format of Excel 2003 and earlier versions, and it cannot be imported. Open the file in Excel or LibreOffice, save it as XLSX and try again.', 'import-users-from-csv-with-meta' );

        return __( 'Invalid file type.', 'import-users-from-csv-with-meta' );
    }

    static function unreadable_message( $extension ){
        $extension = strtolower( (string) $extension );

        if( $extension === 'xml' && !class_exists( 'XMLReader' ) )
            return __( 'XML files cannot be read because this server does not have the xmlreader extension of PHP. Ask your hosting provider to enable it, or save the file as CSV and try again.', 'import-users-from-csv-with-meta' );

        if( $extension === 'xml' )
            return __( 'The XML file could not be read. Check that it is a valid XML file with one element for each user, or save it as CSV and try again.', 'import-users-from-csv-with-meta' );

        if( !class_exists( 'ZipArchive' ) || !class_exists( 'XMLReader' ) )
            return __( 'Spreadsheets cannot be read because this server does not have the zip or the xmlreader extension of PHP. Ask your hosting provider to enable them, or save the file as CSV and try again.', 'import-users-from-csv-with-meta' );

        return __( 'The spreadsheet could not be read. Check that it is not damaged or protected with a password, or save it as CSV and try again.', 'import-users-from-csv-with-meta' );
    }

    function convert_file( $file ){
        $converted = self::to_csv( $file, self::get_extension( $file ) );

        return $converted === false ? $file : $converted;
    }

    static function to_csv( $file, $extension ){
        if( !in_array( $extension, self::get_extensions(), true ) )
            return false;

        $csv_path = ACUI_Private_Files::get_path( 'acui-formats-' . ACUI_Private_Files::random_token() . '.csv' );

        if( ACUI_File_Formats_Reader::to_csv( $file, $csv_path, $extension ) )
            return $csv_path;

        if( file_exists( $csv_path ) )
            @unlink( $csv_path );

        return false;
    }

    static function readable_for_import( $file, $form_data, $key = '' ){
        $cached = '';

        if( $key !== '' && self::is_not_csv( self::get_extension( $file ) ) ){
            $cached = ACUI_Private_Files::get_path( 'acui-formats-' . md5( $key . '|' . $file . '|' . @filesize( $file ) . '|' . @filemtime( $file ) ) . '.csv' );

            if( file_exists( $cached ) ){
                @touch( $cached );
                self::$converted[] = $cached;
                return $cached;
            }
        }

        $readable = apply_filters( 'acui_import_file_path', $file, $form_data );

        if( $readable === $file || strpos( wp_basename( (string) $readable ), 'acui-formats-' ) !== 0 )
            return $readable;

        if( $cached !== '' && @rename( $readable, $cached ) )
            $readable = $cached;

        self::$converted[] = $readable;

        return $readable;
    }

    static function delete_converted(){
        foreach( array_unique( self::$converted ) as $path ){
            if( file_exists( $path ) )
                @unlink( $path );
        }

        self::$converted = array();
    }
}

class ACUI_File_Formats_Reader{
    const OPTIONS = LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE;
    const MAX_COLUMNS = 16384;
    const MAX_ENTRY = 524288000;
    const NS_OFFICE = 'urn:oasis:names:tc:opendocument:xmlns:office:1.0';
    const NS_TABLE = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
    const NS_TEXT = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';

    private $path;
    private $zip;
    private $output;
    private $width = 0;
    private $written = 0;
    private $strings = array();
    private $unescaped_texts = false;
    private $styles = array();
    private $date1904 = false;

    static function to_csv( $path, $csv_path, $extension ){
        if( !class_exists( 'XMLReader' ) || ( $extension !== 'xml' && !class_exists( 'ZipArchive' ) ) )
            return false;

        if( !is_readable( $path ) || !@filesize( $path ) )
            return false;

        $reader = new self();
        $reader->path = $path;
        $previous = libxml_use_internal_errors( true );
        libxml_clear_errors();

        try{
            $reader->output = @fopen( $csv_path, 'w' );
            $done = false;

            if( $reader->output ){
                if( $extension === 'xml' )
                    $done = $reader->read_xml();
                else
                    $done = $reader->read_spreadsheet( $extension );
            }
        } catch( Throwable $e ){
            $done = false;
        }

        if( is_resource( $reader->output ) )
            fclose( $reader->output );

        libxml_clear_errors();
        libxml_use_internal_errors( $previous );

        return $done && $reader->written > 0;
    }

    private function read_spreadsheet( $extension ){
        $this->zip = new ZipArchive();

        if( $this->zip->open( $this->path ) !== true )
            return false;

        $done = ( $extension === 'ods' ) ? $this->read_ods() : $this->read_xlsx();
        $this->zip->close();

        return $done;
    }

    private function open_entry( $name ){
        $stat = $this->zip->statName( $name );

        if( !$stat || $stat['size'] > (int) apply_filters( 'acui_spreadsheet_max_size', self::MAX_ENTRY ) )
            return false;

        $xml = new XMLReader();

        if( strpos( $this->path, '#' ) === false && @$xml->open( 'zip://' . $this->path . '#' . $name, null, self::OPTIONS ) )
            return $xml;

        $content = $this->zip->getFromName( $name );
        $xml = new XMLReader();

        return ( $content !== false && $content !== '' && @$xml->XML( $content, null, self::OPTIONS ) ) ? $xml : false;
    }

    private function has_errors(){
        foreach( libxml_get_errors() as $error ){
            if( $error->level >= LIBXML_ERR_ERROR )
                return true;
        }

        return false;
    }

    private static function attribute( $xml, $local_name ){
        $value = $xml->getAttribute( $local_name );

        if( $value !== null || !$xml->hasAttributes )
            return $value;

        while( $xml->moveToNextAttribute() ){
            if( $xml->localName === $local_name ){
                $value = $xml->value;
                break;
            }
        }

        $xml->moveToElement();

        return $value;
    }

    private static function is_text( $xml ){
        return in_array( $xml->nodeType, array( XMLReader::TEXT, XMLReader::CDATA, XMLReader::WHITESPACE, XMLReader::SIGNIFICANT_WHITESPACE ), true );
    }

    private function write_row( $row ){
        $last = -1;

        foreach( $row as $index => $value ){
            if( (string) $value !== '' )
                $last = max( $last, $index );
        }

        if( $last < 0 )
            return;

        if( $this->written === 0 )
            $this->width = $last + 1;

        $cells = array();

        for( $i = 0; $i < max( $this->width, $last + 1 ); $i++ )
            $cells[] = isset( $row[ $i ] ) ? $row[ $i ] : '';

        if( fputcsv( $this->output, $cells, ',', '"', '' ) === false )
            throw new RuntimeException( 'write' );

        $this->written++;
    }

    private function read_xlsx(){
        $sheet = $this->find_sheet();

        if( $sheet === false )
            return false;

        $this->unescaped_texts = $this->has_unescaped_texts();

        if( $this->zip->locateName( 'xl/styles.xml' ) !== false && !$this->read_styles() )
            return false;

        if( $this->zip->locateName( 'xl/sharedStrings.xml' ) !== false && !$this->read_strings() )
            return false;

        $xml = $this->open_entry( $sheet );

        if( !$xml )
            return false;

        $row = null;
        $cell = null;
        $text = null;
        $phonetic = false;

        while( @$xml->read() ){
            if( $text !== null && self::is_text( $xml ) ){
                $text .= $xml->value;
                continue;
            }

            if( $xml->nodeType === XMLReader::ELEMENT ){
                switch( $xml->localName ){
                    case 'row':
                        $row = $xml->isEmptyElement ? null : array();
                        break;

                    case 'c':
                        if( $row === null || $xml->isEmptyElement )
                            break;

                        $reference = (string) $xml->getAttribute( 'r' );
                        $cell = array(
                            'index' => $reference !== '' ? self::column_index( $reference ) : ( empty( $row ) ? 0 : max( array_keys( $row ) ) + 1 ),
                            'type' => (string) $xml->getAttribute( 't' ),
                            'style' => (int) $xml->getAttribute( 's' ),
                            'value' => '',
                        );
                        break;

                    case 'v':
                    case 't':
                        if( $cell !== null && !$phonetic && !$xml->isEmptyElement )
                            $text = '';
                        break;

                    case 'rPh':
                        $phonetic = !$xml->isEmptyElement;
                        break;
                }
            }
            elseif( $xml->nodeType === XMLReader::END_ELEMENT ){
                switch( $xml->localName ){
                    case 'rPh':
                        $phonetic = false;
                        break;

                    case 'v':
                    case 't':
                        if( $cell !== null && $text !== null )
                            $cell['value'] .= $text;
                        $text = null;
                        break;

                    case 'c':
                        if( $cell !== null && $cell['index'] < self::MAX_COLUMNS )
                            $row[ $cell['index'] ] = $this->xlsx_value( $cell );
                        $cell = null;
                        break;

                    case 'row':
                        if( $row !== null )
                            $this->write_row( $row );
                        $row = null;
                        break;
                }
            }
        }

        $xml->close();

        return !$this->has_errors();
    }

    private function find_sheet(){
        $id = '';
        $default = $this->zip->locateName( 'xl/worksheets/sheet1.xml' ) !== false ? 'xl/worksheets/sheet1.xml' : false;
        $xml = $this->open_entry( 'xl/workbook.xml' );

        if( !$xml )
            return $default;

        while( @$xml->read() ){
            if( $xml->nodeType !== XMLReader::ELEMENT )
                continue;

            if( $xml->localName === 'workbookPr' )
                $this->date1904 = in_array( strtolower( (string) $xml->getAttribute( 'date1904' ) ), array( '1', 'true' ), true );

            if( $xml->localName === 'sheet' ){
                $id = (string) self::attribute( $xml, 'id' );
                break;
            }
        }

        $xml->close();
        $xml = $id === '' ? false : $this->open_entry( 'xl/_rels/workbook.xml.rels' );

        if( !$xml )
            return $default;

        $target = '';

        while( @$xml->read() ){
            if( $xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'Relationship' && $xml->getAttribute( 'Id' ) === $id ){
                $target = (string) $xml->getAttribute( 'Target' );
                break;
            }
        }

        $xml->close();

        if( $target === '' )
            return $default;

        $target = strpos( $target, '/' ) === 0 ? ltrim( $target, '/' ) : 'xl/' . $target;

        return $this->zip->locateName( $target ) !== false ? $target : $default;
    }

    private function read_strings(){
        $xml = $this->open_entry( 'xl/sharedStrings.xml' );

        if( !$xml )
            return false;

        $current = null;
        $text = null;
        $phonetic = false;

        while( @$xml->read() ){
            if( $text !== null && self::is_text( $xml ) ){
                $text .= $xml->value;
            }
            elseif( $xml->nodeType === XMLReader::ELEMENT ){
                if( $xml->localName === 'si' ){
                    if( $xml->isEmptyElement )
                        $this->strings[] = '';
                    else
                        $current = '';
                }
                elseif( $xml->localName === 'rPh' )
                    $phonetic = !$xml->isEmptyElement;
                elseif( $xml->localName === 't' && $current !== null && !$phonetic && !$xml->isEmptyElement )
                    $text = '';
            }
            elseif( $xml->nodeType === XMLReader::END_ELEMENT ){
                if( $xml->localName === 'rPh' )
                    $phonetic = false;
                elseif( $xml->localName === 't' && $text !== null ){
                    $current .= $text;
                    $text = null;
                }
                elseif( $xml->localName === 'si' && $current !== null ){
                    $this->strings[] = self::decode_text( $current );
                    $current = null;
                }
            }
        }

        $xml->close();

        return !$this->has_errors();
    }

    private function read_styles(){
        $xml = $this->open_entry( 'xl/styles.xml' );

        if( !$xml )
            return false;

        $formats = array();
        $in_cells = false;

        while( @$xml->read() ){
            if( $xml->localName === 'cellXfs' )
                $in_cells = ( $xml->nodeType === XMLReader::ELEMENT && !$xml->isEmptyElement );

            if( $xml->nodeType !== XMLReader::ELEMENT )
                continue;

            if( $xml->localName === 'numFmt' )
                $formats[ (int) $xml->getAttribute( 'numFmtId' ) ] = (string) $xml->getAttribute( 'formatCode' );
            elseif( $xml->localName === 'xf' && $in_cells ){
                $id = (int) $xml->getAttribute( 'numFmtId' );
                $this->styles[] = self::describe_format( $id, isset( $formats[ $id ] ) ? $formats[ $id ] : null );
            }
        }

        $xml->close();

        return !$this->has_errors();
    }

    private static function describe_format( $id, $code ){
        if( $code === null ){
            if( $id >= 14 && $id <= 17 )
                return 'date';

            if( ( $id >= 18 && $id <= 21 ) || ( $id >= 45 && $id <= 47 ) )
                return 'time';

            if( $id === 22 )
                return 'datetime';

            return ( ( $id >= 27 && $id <= 36 ) || ( $id >= 50 && $id <= 58 ) ) ? 'auto' : '';
        }

        if( preg_match( '/^0{2,}$/', $code ) )
            return strlen( $code );

        $code = preg_replace( '/"[^"]*"|\\\\.|_.|\*.|\[(?!h+\]|m+\]|s+\])[^\]]*\]/iu', '', $code );
        $code = strtolower( current( explode( ';', (string) $code ) ) );

        if( strpos( $code, 'general' ) !== false || !preg_match( '/[dmyhs]/', $code ) )
            return '';

        $date = (bool) preg_match( '/[dy]/', $code );
        $time = (bool) preg_match( '/[hs]/', $code );

        if( $date && $time )
            return 'datetime';

        return $date ? 'date' : ( $time ? 'time' : 'auto' );
    }

    private function xlsx_value( $cell ){
        $raw = $cell['value'];

        switch( $cell['type'] ){
            case 's':
                if( !isset( $this->strings[ (int) $raw ] ) )
                    throw new RuntimeException( 'string' );

                return $this->strings[ (int) $raw ];

            case 'inlineStr':
            case 'str':
                return $this->unescaped_texts ? $raw : self::decode_text( $raw );

            case 'b':
                return $raw === '1' ? 'TRUE' : 'FALSE';

            case 'e':
                return '';

            case 'd':
                return self::iso_date( $raw );
        }

        if( $raw === '' || !is_numeric( $raw ) )
            return $raw;

        $style = isset( $this->styles[ $cell['style'] ] ) ? $this->styles[ $cell['style'] ] : '';

        if( is_int( $style ) )
            return preg_match( '/^\d+$/', $raw ) ? str_pad( $raw, $style, '0', STR_PAD_LEFT ) : self::number( $raw );

        if( $style === '' || (float) $raw < 0 )
            return self::number( $raw );

        return $this->serial_to_date( (float) $raw, $style );
    }

    private function serial_to_date( $serial, $style ){
        $days = (int) floor( $serial );
        $seconds = (int) round( ( $serial - $days ) * DAY_IN_SECONDS );

        if( $seconds >= DAY_IN_SECONDS ){
            $days++;
            $seconds -= DAY_IN_SECONDS;
        }

        if( $style === 'auto' )
            $style = $serial < 1 ? 'time' : ( $seconds === 0 ? 'date' : 'datetime' );

        $formats = array( 'date' => 'Y-m-d', 'time' => 'H:i:s', 'datetime' => 'Y-m-d H:i:s' );

        if( $this->date1904 )
            $base = gmmktime( 0, 0, 0, 1, 1, 1904 );
        else
            $base = gmmktime( 0, 0, 0, 12, $days < 60 ? 31 : 30, 1899 );

        return gmdate( $formats[ $style ], $base + $days * DAY_IN_SECONDS + $seconds );
    }

    private static function iso_date( $value ){
        if( !preg_match( '/^(-?\d{4,}-\d{2}-\d{2})(?:T(\d{2}:\d{2}(?::\d{2})?))?/', $value, $matches ) )
            return $value;

        if( empty( $matches[2] ) )
            return $matches[1];

        return $matches[1] . ' ' . ( strlen( $matches[2] ) === 5 ? $matches[2] . ':00' : $matches[2] );
    }

    private static function decode_text( $text ){
        if( strpos( $text, '_x' ) === false )
            return $text;

        return preg_replace_callback( '/_x(00[01][0-9A-F]|005F)_/', function( $matches ){
            $code = hexdec( $matches[1] );

            return ( $code < 32 && !in_array( $code, array( 9, 10, 13 ), true ) ) ? $matches[0] : chr( $code );
        }, $text );
    }

    private function has_unescaped_texts(){
        $workbook = $this->zip->getFromName( 'xl/workbook.xml', 4096 );

        return is_string( $workbook ) && (bool) preg_match( '~^' . preg_quote( ACUI_File_Formats_Writer::WORKBOOK_START, '~' ) . '<sheets><sheet name="[^"]*" sheetId="1" r:id="rId1"/></sheets></workbook>$~D', $workbook );
    }

    private static function number( $raw ){
        if( strpbrk( $raw, '.eE' ) === false )
            return $raw;

        if( preg_match( '/^-?(0|[1-9][0-9]{0,14})\.[0-9]{0,9}0$/', $raw ) )
            return $raw;

        $short = str_replace( ',', '.', sprintf( '%.15G', (float) $raw ) );

        if( strpos( $short, 'E' ) === false )
            return $short;

        $long = str_replace( ',', '.', sprintf( '%.15F', (float) $raw ) );

        return abs( (float) $raw ) < 1 ? rtrim( rtrim( $long, '0' ), '.' ) : sprintf( '%.0F', (float) $raw );
    }

    private static function column_index( $reference ){
        $index = 0;

        foreach( str_split( strtoupper( preg_replace( '/[^A-Za-z]/', '', $reference ) ) ) as $letter )
            $index = $index * 26 + ( ord( $letter ) - 64 );

        return max( 0, (int) $index - 1 );
    }

    private function read_ods(){
        $xml = $this->open_entry( 'content.xml' );

        if( !$xml )
            return false;

        $row = null;
        $cell = null;
        $column = 0;
        $skip = null;
        $finished = false;

        while( @$xml->read() ){
            if( $skip !== null ){
                if( $xml->depth > $skip || ( $xml->depth === $skip && $xml->nodeType === XMLReader::END_ELEMENT ) ){
                    if( $xml->depth === $skip )
                        $skip = null;

                    continue;
                }

                $skip = null;
            }

            if( $cell !== null && $cell['paragraphs'] > 0 && self::is_text( $xml ) ){
                $cell['text'] .= $xml->value;
                continue;
            }

            $name = $xml->localName;

            if( $xml->nodeType === XMLReader::ELEMENT ){
                if( $cell !== null && in_array( $name, array( 'annotation', 'frame', 'custom-shape', 'table' ), true ) ){
                    if( !$xml->isEmptyElement )
                        $skip = $xml->depth;

                    continue;
                }

                switch( $name ){
                    case 'table-row':
                        $row = $xml->isEmptyElement ? null : array();
                        $column = 0;
                        break;

                    case 'table-cell':
                    case 'covered-table-cell':
                        if( $row === null )
                            break;

                        $cell = array(
                            'repeat' => max( 1, (int) $xml->getAttributeNs( 'number-columns-repeated', self::NS_TABLE ) ),
                            'type' => (string) $xml->getAttributeNs( 'value-type', self::NS_OFFICE ),
                            'value' => (string) $xml->getAttributeNs( 'value', self::NS_OFFICE ),
                            'date' => (string) $xml->getAttributeNs( 'date-value', self::NS_OFFICE ),
                            'time' => (string) $xml->getAttributeNs( 'time-value', self::NS_OFFICE ),
                            'boolean' => (string) $xml->getAttributeNs( 'boolean-value', self::NS_OFFICE ),
                            'string' => $xml->getAttributeNs( 'string-value', self::NS_OFFICE ),
                            'text' => '',
                            'paragraphs' => 0,
                        );

                        if( $xml->isEmptyElement ){
                            $column = $this->add_ods_cell( $row, $column, $cell );
                            $cell = null;
                        }
                        break;

                    case 'p':
                        if( $cell !== null ){
                            if( $cell['paragraphs'] > 0 )
                                $cell['text'] .= "\n";

                            $cell['paragraphs']++;
                        }
                        break;

                    case 's':
                        if( $cell !== null )
                            $cell['text'] .= str_repeat( ' ', min( 1000, max( 1, (int) $xml->getAttributeNs( 'c', self::NS_TEXT ) ) ) );
                        break;

                    case 'tab':
                        if( $cell !== null )
                            $cell['text'] .= "\t";
                        break;

                    case 'line-break':
                        if( $cell !== null )
                            $cell['text'] .= "\n";
                        break;
                }
            }
            elseif( $xml->nodeType === XMLReader::END_ELEMENT ){
                if( $cell !== null && in_array( $name, array( 'table-cell', 'covered-table-cell' ), true ) ){
                    $column = $this->add_ods_cell( $row, $column, $cell );
                    $cell = null;
                }
                elseif( $name === 'table-row' ){
                    if( $row !== null )
                        $this->write_row( $row );

                    $row = null;
                }
                elseif( $name === 'table' ){
                    $finished = true;
                    break;
                }
            }
        }

        $finished = $finished && !$this->has_errors();
        $xml->close();

        return $finished;
    }

    private function add_ods_cell( &$row, $column, $cell ){
        $value = $this->ods_value( $cell );

        if( $value !== '' ){
            for( $i = 0; $i < $cell['repeat'] && $column + $i < self::MAX_COLUMNS; $i++ )
                $row[ $column + $i ] = $value;
        }

        return min( self::MAX_COLUMNS, $column + $cell['repeat'] );
    }

    private function ods_value( $cell ){
        switch( $cell['type'] ){
            case 'float':
            case 'currency':
            case 'percentage':
                if( preg_match( '/^0\d+$/', $cell['text'] ) && is_numeric( $cell['value'] ) && (float) $cell['text'] === (float) $cell['value'] )
                    return $cell['text'];

                return is_numeric( $cell['value'] ) ? self::number( $cell['value'] ) : $cell['text'];

            case 'date':
                return $cell['date'] === '' ? $cell['text'] : self::iso_date( $cell['date'] );

            case 'time':
                if( preg_match( '/^PT(\d+)H(\d+)M(\d+)/', $cell['time'], $matches ) )
                    return sprintf( '%02d:%02d:%02d', $matches[1], $matches[2], $matches[3] );

                return $cell['text'];

            case 'boolean':
                return $cell['boolean'] === 'true' ? 'TRUE' : 'FALSE';
        }

        return ( $cell['string'] !== null && $cell['text'] === '' ) ? $cell['string'] : $cell['text'];
    }

    private function open_xml(){
        $xml = new XMLReader();

        if( @$xml->open( $this->path, null, self::OPTIONS ) )
            return $xml;

        $content = file_get_contents( $this->path );
        $xml = new XMLReader();

        return ( $content && @$xml->XML( $content, null, self::OPTIONS ) ) ? $xml : false;
    }

    private function read_xml(){
        $records = $this->find_xml_records();

        if( !$records )
            return false;

        $headers = array();
        $found = $this->each_xml_record( $records, function( $row ) use ( &$headers ){
            foreach( array_keys( $row ) as $key )
                $headers[ $key ] = true;
        } );

        if( !$found || empty( $headers ) )
            return false;

        $headers = array_map( 'strval', array_keys( $headers ) );
        fputcsv( $this->output, $headers, ',', '"', '' );

        return $this->each_xml_record( $records, function( $row ) use ( $headers ){
            $line = array();

            foreach( $headers as $key )
                $line[] = isset( $row[ $key ] ) ? $row[ $key ] : '';

            if( implode( '', $line ) === '' )
                return;

            if( fputcsv( $this->output, $line, ',', '"', '' ) === false )
                throw new RuntimeException( 'write' );

            $this->written++;
        } );
    }

    private function find_xml_records(){
        $xml = $this->open_xml();

        if( !$xml )
            return false;

        $counts = array();
        $siblings = array();
        $stack = array();
        $complex = array();

        while( @$xml->read() ){
            if( $xml->nodeType !== XMLReader::ELEMENT )
                continue;

            $depth = $xml->depth;
            $stack[ $depth ] = $xml->name;

            if( $depth >= 2 )
                $complex[ ( $depth - 1 ) . '|' . $stack[ $depth - 1 ] ] = true;

            if( $xml->hasAttributes )
                $complex[ $depth . '|' . $xml->name ] = true;

            foreach( array_keys( $siblings ) as $deeper ){
                if( $deeper <= $depth )
                    continue;

                $counts = self::merge_counts( $counts, $deeper, $siblings[ $deeper ] );
                unset( $siblings[ $deeper ] );
            }

            if( $depth < 1 || $depth > 3 )
                continue;

            $siblings[ $depth ][ $xml->name ] = isset( $siblings[ $depth ][ $xml->name ] ) ? $siblings[ $depth ][ $xml->name ] + 1 : 1;
        }

        $xml->close();

        if( $this->has_errors() )
            return false;

        foreach( $siblings as $depth => $names )
            $counts = self::merge_counts( $counts, $depth, $names );

        $candidates = array_intersect_key( $counts, $complex );
        $best = null;

        foreach( empty( $candidates ) ? $counts : $candidates as $key => $count ){
            list( $depth, $name ) = explode( '|', $key, 2 );

            if( $best === null || $count > $best['count'] || ( $count === $best['count'] && (int) $depth < $best['depth'] ) )
                $best = array( 'depth' => (int) $depth, 'name' => $name, 'count' => $count );
        }

        return $best === null ? false : apply_filters( 'acui_import_xml_records', $best, $this->path );
    }

    private static function merge_counts( $counts, $depth, $names ){
        foreach( $names as $name => $count ){
            $key = $depth . '|' . $name;

            if( !isset( $counts[ $key ] ) || $count > $counts[ $key ] )
                $counts[ $key ] = $count;
        }

        return $counts;
    }

    private function each_xml_record( $records, $callback ){
        $xml = $this->open_xml();

        if( !$xml )
            return false;

        $found = 0;

        while( @$xml->read() ){
            if( $xml->nodeType !== XMLReader::ELEMENT || $xml->depth !== $records['depth'] || $xml->name !== $records['name'] )
                continue;

            $node = @$xml->expand();

            if( $node === false )
                break;

            $found++;
            call_user_func( $callback, self::flatten_xml_node( $node ) );
        }

        $xml->close();

        return $found > 0 && !$this->has_errors();
    }

    private static function flatten_xml_node( $node, $prefix = '' ){
        $row = array();

        foreach( $node->childNodes as $child ){
            if( $child->nodeType !== XML_ELEMENT_NODE )
                continue;

            $key = ( $prefix === '' ? '' : $prefix . '_' ) . $child->localName;
            $has_elements = false;

            foreach( $child->childNodes as $grandchild ){
                if( $grandchild->nodeType === XML_ELEMENT_NODE ){
                    $has_elements = true;
                    break;
                }
            }

            if( $has_elements ){
                foreach( self::flatten_xml_node( $child, $key ) as $sub_key => $value )
                    $row[ $sub_key ] = isset( $row[ $sub_key ] ) && $row[ $sub_key ] !== '' ? $row[ $sub_key ] . ',' . $value : $value;

                continue;
            }

            $value = trim( $child->textContent );
            $row[ $key ] = isset( $row[ $key ] ) && $row[ $key ] !== '' ? $row[ $key ] . ',' . $value : $value;

            if( $child->hasAttributes() ){
                foreach( $child->attributes as $attribute )
                    $row[ $key . '_' . $attribute->localName ] = $attribute->value;
            }
        }

        if( $node->hasAttributes() ){
            foreach( $node->attributes as $attribute ){
                $key = ( $prefix === '' ? $node->localName : $prefix ) . '_' . $attribute->localName;

                if( !isset( $row[ $key ] ) )
                    $row[ $key ] = $attribute->value;
            }
        }

        return $row;
    }
}

class ACUI_File_Formats_Writer{
    const WORKBOOK_START = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';

    static function get_mime_types(){
        return array(
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
            'xml' => 'application/xml; charset=utf-8',
        );
    }

    static function convert( $converted, $csv_path, $format, $exporter ){
        if( !empty( $converted ) || !array_key_exists( $format, self::get_mime_types() ) )
            return $converted;

        $writer = new self();

        $destination = $csv_path . '.' . $format;
        $delimiter = is_object( $exporter ) && method_exists( $exporter, 'get_delimiter' ) ? $exporter->get_delimiter() : ',';
        $escape = ACUIHelper()->get_csv_escape();

        try{
            switch( $format ){
                case 'xlsx':
                    $done = $writer->write_xlsx( $csv_path, $destination, $delimiter, $escape );
                    break;

                case 'ods':
                    $done = $writer->write_ods( $csv_path, $destination, $delimiter, $escape );
                    break;

                default:
                    $done = $writer->write_xml( $csv_path, $destination, $delimiter, $escape );
            }
        } catch( Throwable $e ){
            $done = false;
        }

        if( !$done ){
            @unlink( $destination );
            return $converted;
        }

        $mime_types = self::get_mime_types();

        return array( 'path' => $destination, 'mime' => $mime_types[ $format ] );
    }

    function read_rows( $csv_path, $delimiter, $escape, $callback ){
        $handle = @fopen( $csv_path, 'r' );

        if( !$handle )
            return false;

        $first = true;

        while( ( $row = fgetcsv( $handle, 0, $delimiter, '"', $escape ) ) !== false ){
            if( $row === array( null ) )
                continue;

            if( $first ){
                $row[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $row[0] );
            }

            call_user_func( $callback, array_map( array( $this, 'clean_value' ), $row ), $first );
            $first = false;
        }

        fclose( $handle );

        return !$first;
    }

    function clean_value( $value ){
        $value = wp_check_invalid_utf8( (string) $value, true );
        $value = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value );

        return (string) $value;
    }

    function is_number( $value ){
        return (bool) preg_match( '/^-?(0|[1-9][0-9]{0,14})(\.[0-9]{1,10})?$/', $value );
    }

    function xml( $value ){
        return htmlspecialchars( $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
    }

    function xlsx_text( $value ){
        return $this->xml( preg_replace( '/_(?=x[0-9A-Fa-f]{4}_)/', '_x005F_', $value ) );
    }

    function column_letter( $index ){
        $letter = '';

        for( $index++; $index > 0; $index = intdiv( $index - 1, 26 ) )
            $letter = chr( 65 + ( $index - 1 ) % 26 ) . $letter;

        return $letter;
    }

    function save_zip( $destination, $files, $stored = '' ){
        if( !class_exists( 'ZipArchive' ) )
            return false;

        $zip = new ZipArchive();

        if( $zip->open( $destination, ZipArchive::CREATE | ZipArchive::OVERWRITE ) !== true )
            return false;

        foreach( $files as $name => $file ){
            $added = is_array( $file ) ? $zip->addFile( $file['path'], $name ) : $zip->addFromString( $name, $file );

            if( !$added ){
                $zip->unchangeAll();
                $zip->close();
                return false;
            }
        }

        if( $stored !== '' )
            $zip->setCompressionName( $stored, ZipArchive::CM_STORE );

        return $zip->close();
    }

    function write_xlsx( $csv_path, $destination, $delimiter, $escape ){
        $sheet_path = $destination . '.sheet.xml';
        $sheet = @fopen( $sheet_path, 'w' );

        if( !$sheet )
            return false;

        fwrite( $sheet, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>' );

        $row_number = 0;
        $read = $this->read_rows( $csv_path, $delimiter, $escape, function( $row, $is_header ) use ( $sheet, &$row_number ){
            $row_number++;
            $xml = '<row r="' . $row_number . '">';

            foreach( $row as $index => $value ){
                if( $value === '' )
                    continue;

                $reference = $this->column_letter( $index ) . $row_number;

                if( !$is_header && $this->is_number( $value ) ){
                    $xml .= '<c r="' . $reference . '"><v>' . $value . '</v></c>';
                    continue;
                }

                if( function_exists( 'mb_substr' ) && strlen( $value ) > 32767 )
                    $value = mb_substr( $value, 0, 32767, 'UTF-8' );

                $xml .= '<c r="' . $reference . '" t="inlineStr"' . ( $is_header ? ' s="1"' : '' ) . '><is><t xml:space="preserve">' . $this->xlsx_text( $value ) . '</t></is></c>';
            }

            fwrite( $sheet, $xml . '</row>' );
        } );

        fwrite( $sheet, '</sheetData></worksheet>' );
        fclose( $sheet );

        if( !$read ){
            @unlink( $sheet_path );
            return false;
        }

        $done = $this->save_zip( $destination, array(
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => self::WORKBOOK_START . '<fileVersion appName="acui"/><sheets><sheet name="' . $this->xml( $this->get_sheet_name() ) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            'xl/worksheets/sheet1.xml' => array( 'path' => $sheet_path ),
        ) );

        @unlink( $sheet_path );

        return $done;
    }

    function write_ods( $csv_path, $destination, $delimiter, $escape ){
        $content_path = $destination . '.content.xml';
        $content = @fopen( $content_path, 'w' );

        if( !$content )
            return false;

        fwrite( $content, '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0" xmlns:fo="urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0" office:version="1.2"><office:automatic-styles><style:style style:name="ce1" style:family="table-cell"><style:text-properties fo:font-weight="bold"/></style:style></office:automatic-styles><office:body><office:spreadsheet><table:table table:name="' . $this->xml( $this->get_sheet_name() ) . '">' );

        $read = $this->read_rows( $csv_path, $delimiter, $escape, function( $row, $is_header ) use ( $content ){
            $xml = '<table:table-row>';

            foreach( $row as $value ){
                if( $value === '' ){
                    $xml .= '<table:table-cell/>';
                    continue;
                }

                if( !$is_header && $this->is_number( $value ) ){
                    $xml .= '<table:table-cell office:value-type="float" office:value="' . $value . '"><text:p>' . $value . '</text:p></table:table-cell>';
                    continue;
                }

                $paragraphs = '';
                foreach( preg_split( '/\r\n|\r|\n/', $value ) as $line )
                    $paragraphs .= '<text:p>' . $this->xml( $line ) . '</text:p>';

                $xml .= '<table:table-cell office:value-type="string"' . ( $is_header ? ' table:style-name="ce1"' : '' ) . '>' . $paragraphs . '</table:table-cell>';
            }

            fwrite( $content, $xml . '</table:table-row>' );
        } );

        fwrite( $content, '</table:table></office:spreadsheet></office:body></office:document-content>' );
        fclose( $content );

        if( !$read ){
            @unlink( $content_path );
            return false;
        }

        $done = $this->save_zip( $destination, array(
            'mimetype' => 'application/vnd.oasis.opendocument.spreadsheet',
            'META-INF/manifest.xml' => '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0" manifest:version="1.2"><manifest:file-entry manifest:full-path="/" manifest:version="1.2" manifest:media-type="application/vnd.oasis.opendocument.spreadsheet"/><manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/><manifest:file-entry manifest:full-path="styles.xml" manifest:media-type="text/xml"/><manifest:file-entry manifest:full-path="meta.xml" manifest:media-type="text/xml"/></manifest:manifest>',
            'meta.xml' => '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<office:document-meta xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:meta="urn:oasis:names:tc:opendocument:xmlns:meta:1.0" office:version="1.2"><office:meta/></office:document-meta>',
            'styles.xml' => '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<office:document-styles xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0" office:version="1.2"><office:styles/></office:document-styles>',
            'content.xml' => array( 'path' => $content_path ),
        ), 'mimetype' );

        @unlink( $content_path );

        return $done;
    }

    function write_xml( $csv_path, $destination, $delimiter, $escape ){
        if( !class_exists( 'XMLWriter' ) )
            return false;

        $writer = new XMLWriter();

        if( !$writer->openUri( $destination ) )
            return false;

        $root = $this->element_name( apply_filters( 'acui_export_xml_root', 'users' ), 'users' );
        $item = $this->element_name( apply_filters( 'acui_export_xml_item', 'user' ), 'user' );

        $writer->setIndent( true );
        $writer->setIndentString( "\t" );
        $writer->startDocument( '1.0', 'UTF-8' );
        $writer->startElement( $root );

        $names = array();
        $read = $this->read_rows( $csv_path, $delimiter, $escape, function( $row, $is_header ) use ( $writer, $item, &$names ){
            if( $is_header ){
                foreach( $row as $index => $header ){
                    $name = $this->element_name( $header, 'column_' . ( $index + 1 ) );
                    $base = $name;

                    for( $i = 2; in_array( $name, $names, true ); $i++ )
                        $name = $base . '_' . $i;

                    $names[ $index ] = $name;
                }

                return;
            }

            $writer->startElement( $item );

            foreach( $names as $index => $name )
                $writer->writeElement( $name, isset( $row[ $index ] ) ? $row[ $index ] : '' );

            $writer->endElement();
            $writer->flush();
        } );

        $writer->endElement();
        $writer->endDocument();
        $writer->flush();

        return $read;
    }

    function element_name( $name, $fallback ){
        $start = 'A-Za-z_\x{C0}-\x{D6}\x{D8}-\x{F6}\x{F8}-\x{2FF}\x{370}-\x{37D}\x{37F}-\x{1FFF}\x{200C}-\x{200D}\x{2070}-\x{218F}\x{2C00}-\x{2FEF}\x{3001}-\x{D7FF}\x{F900}-\x{FDCF}\x{FDF0}-\x{FFFD}\x{10000}-\x{EFFFF}';
        $chars = $start . '0-9.\-\x{B7}\x{300}-\x{36F}\x{203F}-\x{2040}';

        $name = remove_accents( trim( (string) $name ) );

        if( preg_match( '/^[' . $start . '][' . $chars . ']*$/u', $name ) && stripos( $name, 'xml' ) !== 0 )
            return $name;

        $name = preg_replace( '/[^' . $chars . ']+/u', '_', $name );
        $name = trim( (string) $name, '_' );

        if( $name === '' )
            return $fallback;

        if( !preg_match( '/^[' . $start . ']/u', $name ) || stripos( $name, 'xml' ) === 0 )
            $name = '_' . $name;

        return $name;
    }

    function get_sheet_name(){
        $name = apply_filters( 'acui_export_sheet_name', __( 'Users', 'import-users-from-csv-with-meta' ) );
        $name = str_replace( array( '\\', '/', '?', '*', '[', ']', ':' ), ' ', (string) $name );

        return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 31, 'UTF-8' ) : substr( $name, 0, 31 );
    }
}

$acui_file_formats = new ACUI_File_Formats();
$acui_file_formats->hooks();
