<?php
/* ==========================================================================
   CLASS: AI_Site_Importer_Extractor (ZIP extraction)
   ========================================================================== */
defined( 'ABSPATH' ) || exit;

class AI_Site_Importer_Extractor {
    public function extract_zip( $zip_file_path, $zip_file_name, $expected = null ) {
        $preflight = array();
        if ( ! class_exists( 'AI_Site_Importer_SiteMirror_Package' ) ) {
            return new WP_Error( 'ais_preflight_missing', __( 'The ZIP safety checker is not loaded; import stopped.', 'ai-site-importer' ) );
        }
        $preflight = AI_Site_Importer_SiteMirror_Package::validate_zip( $zip_file_path );
        if ( is_wp_error( $preflight ) ) { return $preflight; }
        if ( ! is_array( $preflight ) ) { $preflight = array(); }
        if ( null !== $expected ) {
            if ( ! in_array( $expected, array( 'static', 'migration' ), true ) ) {
                return new WP_Error( 'ais_import_choice', 'Choose Static HTML or WordPress before importing.' );
            }
            if ( 'static' === $expected && ! empty( $preflight['has_manifest'] ) ) {
                return new WP_Error( 'ais_wrong_format', 'This ZIP contains a SiteMirror package. Choose WordPress and try again. No pages were changed.' );
            }
            if ( 'migration' === $expected && empty( $preflight['has_manifest'] ) ) {
                return new WP_Error( 'ais_wrong_format', 'This ZIP has no SiteMirror manifest. Choose Static HTML for an HTML site, or select a SiteMirror WordPress ZIP. No pages were changed.' );
            }
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        if ( ! WP_Filesystem() ) {
            return new WP_Error( 'filesystem_error', __( 'Failed to initialize WordPress filesystem API.', 'ai-site-importer' ) );
        }
        global $wp_filesystem;
        $upload_dir = wp_upload_dir();
        if ( ! empty( $upload_dir['error'] ) ) {
            return new WP_Error( 'upload_dir_error', $upload_dir['error'] );
        }
        $base_dir = trailingslashit( $upload_dir['basedir'] ) . 'imported-sites/';
        $base_url = trailingslashit( $upload_dir['baseurl'] ) . 'imported-sites/';
        if ( ! file_exists( $base_dir ) ) {
            wp_mkdir_p( $base_dir );
        }
        $site_slug = sanitize_title_with_dashes( pathinfo( $zip_file_name, PATHINFO_FILENAME ) );
        $folder_name = $site_slug . '-' . uniqid();
        $dest_path = trailingslashit( $base_dir . $folder_name );
        $dest_url = ai_site_importer_asset_scheme( trailingslashit( $base_url . $folder_name ) );
        if ( ! wp_mkdir_p( $dest_path ) ) {
            return new WP_Error( 'mkdir_error', __( 'Could not create destination directory for extraction.', 'ai-site-importer' ) );
        }
        $safe_extract = $this->extract_static_zip( $zip_file_path, $dest_path );
        if ( is_wp_error( $safe_extract ) ) {
            $wp_filesystem->delete( $dest_path, true );
            return $safe_extract;
        }

        // The safe extractor normalises Windows backslashes before writing, so
        // old ZIPs no longer need a second repair pass. Keep the repair helper
        // for already-extracted legacy sessions and unusual host behaviour.
        $repaired = $this->repair_backslash_entries( $dest_path );

        $this->clean_extracted_dir( $dest_path );
        $this->normalize_extracted_dir( $dest_path );

        $entry_point = $this->discover_entry_point( $dest_path, $dest_url );
        $active_dir_path = $entry_point['dir_path'];
        $active_url      = $entry_point['url'];
        if ( null !== $expected && ( ( 'migration' === $expected ) !== (bool) AI_Site_Importer_SiteMirror_Package::load( $active_dir_path, false ) ) ) {
            $wp_filesystem->delete( $dest_path, true );
            return new WP_Error( 'ais_manifest_invalid', 'The SiteMirror package is incomplete or invalid. Export a fresh ZIP. No pages were changed.' );
        }

        return array(
            'success'       => true,
            'dir_path'      => $active_dir_path,
            'url'           => $active_url,
            'root_dir_path' => $dest_path,
            'root_url'      => $dest_url,
            'folder_name'   => $folder_name,
            'repaired_paths' => $repaired,
            'skipped_server_files' => (int) ( $safe_extract['skipped_files'] ?? ( $preflight['blocked_files'] ?? 0 ) ),
            'skipped_server_samples' => (array) ( $safe_extract['skipped_samples'] ?? ( $preflight['blocked_samples'] ?? array() ) ),
            'extracted_files' => (int) ( $safe_extract['extracted_files'] ?? 0 ),
        );
    }

    /**
     * Extract only inert/static files from an uploaded website ZIP.
     *
     * Server-executable members are skipped before they ever touch wp-content/uploads.
     * This preserves the security boundary while allowing mixed legacy exports to
     * import their HTML/CSS/JS/assets instead of failing the whole migration.
     *
     * @return array|WP_Error
     */
    private function extract_static_zip( $zip_file_path, $dest_path ) {
        if ( ! class_exists( 'ZipArchive' ) ) {
            return new WP_Error( 'ais_ziparchive_required', __( 'SiteMirror needs the PHP ZipArchive extension for safe website imports.', 'ai-site-importer' ) );
        }

        $zip = new ZipArchive();
        $opened = $zip->open( $zip_file_path );
        if ( true !== $opened ) {
            return new WP_Error( 'ais_zip_open', __( 'The ZIP archive could not be opened.', 'ai-site-importer' ) );
        }

        $dest_path = trailingslashit( $dest_path );
        $skipped = 0;
        $written = 0;
        $samples = array();
        // v8.3: enforce limits on bytes actually written. Central-directory
        // sizes are attacker-controlled, so the preflight alone cannot stop a ZIP bomb.
        $max_total = (int) apply_filters( 'ais_zip_max_total_bytes', 1536 * 1024 * 1024 );
        $max_file  = (int) apply_filters( 'ais_zip_max_file_bytes', 256 * 1024 * 1024 );
        $total_out = 0;

        for ( $i = 0; $i < $zip->numFiles; $i++ ) {
            $stat = $zip->statIndex( $i );
            if ( ! is_array( $stat ) ) continue;

            $raw_name = (string) ( $stat['name'] ?? '' );
            $name = str_replace( '\\', '/', $raw_name );
            $name = ltrim( preg_replace( '#/+#', '/', $name ), '/' );

            if ( '' === $name || str_contains( $name, "\0" ) || preg_match( '#(^|/)\.\.(/|$)#', $name ) ) {
                $zip->close();
                return new WP_Error( 'ais_zip_path', __( 'The ZIP contains an unsafe file path.', 'ai-site-importer' ) );
            }

            if ( $zip->getExternalAttributesIndex( $i, $zip_os, $zip_attrs ) ) $stat['external_attributes'] = $zip_attrs;
            if ( isset( $stat['external_attributes'] ) ) {
                $mode = ( (int) $stat['external_attributes'] >> 16 ) & 0170000;
                if ( 0120000 === $mode ) {
                    $zip->close();
                    return new WP_Error( 'ais_zip_symlink', __( 'Symlinks are not allowed in imported ZIP packages.', 'ai-site-importer' ) );
                }
            }

            $is_dir = str_ends_with( $name, '/' );
            $target = $dest_path . $name;

            if ( $is_dir ) {
                if ( ! file_exists( $target ) && ! wp_mkdir_p( $target ) ) {
                    $zip->close();
                    return new WP_Error( 'ais_zip_mkdir', __( 'A folder from the ZIP could not be created.', 'ai-site-importer' ) );
                }
                continue;
            }

            $base = basename( $name );
            if ( self::is_executable_upload( $base ) ) {
                $skipped++;
                if ( count( $samples ) < 5 ) $samples[] = $name;
                continue;
            }

            $target_dir = dirname( $target );
            if ( ! file_exists( $target_dir ) && ! wp_mkdir_p( $target_dir ) ) {
                $zip->close();
                return new WP_Error( 'ais_zip_mkdir', __( 'A folder from the ZIP could not be created.', 'ai-site-importer' ) );
            }

            $in = $zip->getStream( $raw_name );
            if ( ! is_resource( $in ) ) {
                $zip->close();
                return new WP_Error( 'ais_zip_read', __( 'A file inside the ZIP could not be read.', 'ai-site-importer' ) );
            }
            $out = @fopen( $target, 'wb' );
            if ( ! is_resource( $out ) ) {
                fclose( $in );
                $zip->close();
                return new WP_Error( 'ais_zip_write', __( 'A file from the ZIP could not be written to the uploads directory.', 'ai-site-importer' ) );
            }

            $ok = true;
            $file_out = 0;
            while ( ! feof( $in ) ) {
                $chunk = fread( $in, 1024 * 1024 );
                if ( false === $chunk || ( '' !== $chunk && strlen( $chunk ) !== fwrite( $out, $chunk ) ) ) {
                    $ok = false;
                    break;
                }
                $file_out  += strlen( $chunk );
                $total_out += strlen( $chunk );
                if ( $file_out > $max_file || $total_out > $max_total ) {
                    fclose( $in );
                    fclose( $out );
                    @unlink( $target );
                    $zip->close();
                    return new WP_Error( 'ais_zip_bomb', __( 'The ZIP expanded beyond the safe size limit and was stopped.', 'ai-site-importer' ) );
                }
            }
            fclose( $in );
            fclose( $out );

            if ( ! $ok ) {
                @unlink( $target );
                $zip->close();
                return new WP_Error( 'ais_zip_write', __( 'A file from the ZIP could not be extracted completely.', 'ai-site-importer' ) );
            }

            @chmod( $target, 0644 );
            $written++;
        }

        $zip->close();
        return array(
            'extracted_files' => $written,
            'skipped_files'   => $skipped,
            'skipped_samples' => $samples,
        );
    }

    /**
     * Rebuilds folder structure from ZIPs that stored Windows-style paths.
     *
     * The ZIP format requires forward slashes, but several Windows tools
     * (PowerShell's Compress-Archive among them) write backslashes instead.
     * PHP's unzip then treats "assets\img\photo.jpg" as ONE filename, so the
     * assets/ folder never exists: every image 404s on the live site and the
     * Media Library sideloader can't find the files either.
     *
     * This moves any such entry back to its real nested path.
     *
     * @return int Number of files repaired.
     */
    private function repair_backslash_entries( $dir_path ) {
        $dir_path = trailingslashit( $dir_path );
        $entries  = @scandir( $dir_path );

        if ( ! is_array( $entries ) ) {
            return 0;
        }

        $real_base = realpath( $dir_path );
        if ( ! $real_base ) {
            return 0;
        }
        $real_base = trailingslashit( $real_base );

        $repaired = 0;

        foreach ( $entries as $entry ) {
            if ( '.' === $entry || '..' === $entry ) {
                continue;
            }
            if ( false === strpos( $entry, '\\' ) ) {
                continue;
            }

            $source = $dir_path . $entry;
            if ( ! is_file( $source ) ) {
                continue;
            }

            // Normalise, then refuse anything trying to climb out of the
            // extraction folder via ..\ segments.
            $relative = str_replace( '\\', '/', $entry );
            $relative = ltrim( preg_replace( '#/+#', '/', $relative ), '/' );

            $segments = array();
            foreach ( explode( '/', $relative ) as $segment ) {
                if ( '' === $segment || '.' === $segment || '..' === $segment ) {
                    continue;
                }
                $segments[] = $segment;
            }
            if ( empty( $segments ) ) {
                continue;
            }

            $target     = $dir_path . implode( '/', $segments );
            $target_dir = dirname( $target );

            if ( ! file_exists( $target_dir ) ) {
                wp_mkdir_p( $target_dir );
            }

            $real_target_dir = realpath( $target_dir );
            if ( ! $real_target_dir || 0 !== strpos( trailingslashit( $real_target_dir ), $real_base ) ) {
                continue;
            }

            if ( @rename( $source, $target ) ) {
                $repaired++;
            }
        }

        return $repaired;
    }

    /**
     * Deep Auto-Discovery for Entry Point:
     * Scans directory at all depths to locate the primary index.html file
     * (supporting Next.js, React/Vite, Vue, Nuxt, Angular, Svelte, Astro, Tailwind, Webflow, Bolt.new, v0.dev, Lovable, Relume, or raw exports).
     * Sets the containing directory as the active base root.
     */
    public function discover_entry_point( $dir_path, $dest_url ) {
        $dir_path = trailingslashit( $dir_path );
        $dest_url = trailingslashit( $dest_url );

        // 1. Direct match at root
        if ( is_file( $dir_path . 'sitemirror-package.json' ) || file_exists( $dir_path . 'index.html' ) || file_exists( $dir_path . 'index.htm' ) ) {
            return array(
                'dir_path' => $dir_path,
                'url'      => $dest_url,
            );
        }

        // 2. Priority check for common framework export directories
        $framework_dirs = array(
            'out', 'dist', 'build', 'public', 'export', 'webflow', 'site', 'app', 'client',
            '.output/public', '.next/server/pages', 'lovable', 'bolt', 'v0', 'release', 'www', 'output'
        );
        foreach ( $framework_dirs as $sub ) {
            $candidate_dir = $dir_path . $sub . '/';
            if ( is_dir( $candidate_dir ) && ( file_exists( $candidate_dir . 'index.html' ) || file_exists( $candidate_dir . 'index.htm' ) ) ) {
                return array(
                    'dir_path' => $candidate_dir,
                    'url'      => $dest_url . $sub . '/',
                );
            }
        }

        // 3. Deep scan across all depths to find shallowest index.html
        $best_dir   = '';
        $best_depth = 9999;
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $dir_path, RecursiveDirectoryIterator::SKIP_DOTS )
            );
            foreach ( $iterator as $file ) {
                if ( $file->isFile() && in_array( strtolower( $file->getFilename() ), array( 'index.html', 'index.htm' ), true ) ) {
                    $containing_dir = trailingslashit( dirname( $file->getPathname() ) );
                    $rel            = substr( $containing_dir, strlen( $dir_path ) );
                    $depth          = count( array_filter( explode( '/', str_replace( '\\', '/', $rel ) ) ) );
                    if ( $depth < $best_depth ) {
                        $best_depth = $depth;
                        $best_dir   = $containing_dir;
                    }
                }
            }
        } catch ( Exception $e ) {}

        if ( ! empty( $best_dir ) && is_dir( $best_dir ) ) {
            $rel_sub = ltrim( str_replace( '\\', '/', substr( $best_dir, strlen( $dir_path ) ) ), '/' );
            return array(
                'dir_path' => $best_dir,
                'url'      => $dest_url . $rel_sub,
            );
        }

        // 4. Fallback: find directory with the most HTML files if no index.html found
        $dir_html_counts = array();
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $dir_path, RecursiveDirectoryIterator::SKIP_DOTS )
            );
            foreach ( $iterator as $file ) {
                if ( $file->isFile() && in_array( strtolower( $file->getExtension() ), array( 'html', 'htm' ), true ) ) {
                    $c_dir = trailingslashit( dirname( $file->getPathname() ) );
                    $dir_html_counts[ $c_dir ] = ( isset( $dir_html_counts[ $c_dir ] ) ? $dir_html_counts[ $c_dir ] : 0 ) + 1;
                }
            }
        } catch ( Exception $e ) {}

        if ( ! empty( $dir_html_counts ) ) {
            arsort( $dir_html_counts );
            $most_html_dir = key( $dir_html_counts );
            if ( ! empty( $most_html_dir ) && is_dir( $most_html_dir ) ) {
                $rel_sub = ltrim( str_replace( '\\', '/', substr( $most_html_dir, strlen( $dir_path ) ) ), '/' );
                return array(
                    'dir_path' => $most_html_dir,
                    'url'      => $dest_url . $rel_sub,
                );
            }
        }

        return array(
            'dir_path' => $dir_path,
            'url'      => $dest_url,
        );
    }

    private function clean_extracted_dir( $dir_path ) {
        $dir_path = trailingslashit( $dir_path );
        if ( ! is_dir( $dir_path ) ) { return; }
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $dir_path, RecursiveDirectoryIterator::SKIP_DOTS ),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ( $iterator as $item ) {
                $filename = $item->getFilename();
                if ( $filename === '.DS_Store' || $filename === 'Thumbs.db' || strpos( $filename, '._' ) === 0 ) {
                    @unlink( $item->getPathname() );
                } elseif ( $item->isDir() && $filename === '__MACOSX' ) {
                    $this->delete_dir( $item->getPathname() );
                } elseif ( ! $item->isDir() && self::is_executable_upload( $filename ) ) {
                    // Extracted files live under wp-content/uploads, which
                    // most hosts will happily execute. A static site has no
                    // business shipping server-side code, so it never lands.
                    @unlink( $item->getPathname() );
                }
            }
        } catch ( Exception $e ) {}
    }

    /**
     * Whether a file would be executed by the server if left in uploads.
     */
    public static function is_executable_upload( $filename ) {
        $name = strtolower( $filename );

        if ( in_array( $name, array( '.htaccess', '.htpasswd', '.user.ini', 'php.ini', 'web.config', '.env' ), true ) ) {
            return true;
        }

        $blocked = array( 'php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'pht', 'phpt', 'phps', 'phtml', 'phtm', 'pgif', 'phar', 'inc', 'shtml', 'shtm', 'stm', 'cgi', 'fcgi', 'pl', 'py', 'rb', 'sh', 'bash', 'bat', 'cmd', 'com', 'exe', 'dll', 'msi', 'jar', 'jsp', 'jspx', 'asp', 'aspx', 'ashx', 'cfm' );

        // Double extensions such as photo.php.jpg are the usual dodge, so
        // every segment is checked, not just the last one.
        $parts = explode( '.', $name );
        array_shift( $parts );
        foreach ( $parts as $part ) {
            if ( in_array( $part, $blocked, true ) ) {
                return true;
            }
        }

        return false;
    }

    public function delete_dir( $dir_path ) {
        if ( ! is_dir( $dir_path ) ) { return; }
        $files = array_diff( scandir( $dir_path ), array( '.', '..' ) );
        foreach ( $files as $file ) {
            $path = $dir_path . DIRECTORY_SEPARATOR . $file;
            if ( is_dir( $path ) ) {
                $this->delete_dir( $path );
            } else {
                @unlink( $path );
            }
        }
        @rmdir( $dir_path );
    }

    private function normalize_extracted_dir( $dir_path ) {
        $dir_path = trailingslashit( $dir_path );
        $max_iterations = 10;
        while ( $max_iterations-- > 0 ) {
            $files = array_diff( scandir( $dir_path ), array( '.', '..' ) );
            if ( count( $files ) === 1 ) {
                $single_item = reset( $files );
                $single_item_path = $dir_path . $single_item;
                if ( is_dir( $single_item_path ) ) {
                    $single_item_path = trailingslashit( $single_item_path );
                    $sub_files = array_diff( scandir( $single_item_path ), array( '.', '..' ) );
                    foreach ( $sub_files as $sub_file ) {
                        rename( $single_item_path . $sub_file, $dir_path . $sub_file );
                    }
                    @rmdir( $single_item_path );
                    continue;
                }
            }
            break;
        }
    }
}
