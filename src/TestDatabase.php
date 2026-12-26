<?php
declare(strict_types=1);
/*
 * This file is part of the CitOmni framework.
 * Low overhead, high performance, ready for anything.
 *
 * For more information, visit https://github.com/citomni
 *
 * Copyright (c) 2012-present Lars Grove Mortensen
 * SPDX-License-Identifier: MIT
 *
 * For full copyright, trademark, and license information,
 * please see the LICENSE file distributed with this source code.
 */

namespace CitOmni\Testing;

/**
 * TestDatabase: Database of its own for one suite run, on the MySQL or MariaDB server of the tests.
 *
 * Gives a suite an empty database that no other run uses, and drops it again. The connection is
 * the same for every suite: The user citomni_test on 127.0.0.1:3306, whose rights are meant to end
 * at the databases whose names start with PREFIX. No setting selects another server.
 *
 * Rules:
 * - Drop only the database that create() made for the object.
 * - Take the password from CITOMNI_TEST_PASSWORD only; unset means no password. Never print it,
 *   write it to disk or pass it on a command line.
 */
class TestDatabase {

	/** Address of the server. */
	private const string HOST = '127.0.0.1';

	/** TCP port of the server. */
	private const int PORT = 3306;

	/** User of the server. */
	private const string USER = 'citomni_test';

	/** Start of the name of every database of a suite. */
	private const string PREFIX = 'citomni_test_';

	/** Whether the database is gone. */
	private bool $dropped = false;


	/**
	 * Take over a database that create() has made.
	 *
	 * @param  \mysqli  $connection  Connection to the server with the database selected.
	 * @param  string  $name  Name of the database.
	 */
	private function __construct(public readonly \mysqli $connection, public readonly string $name) {
	}


	/**
	 * Create an empty database, which is dropped when the suite ends.
	 *
	 * Behavior:
	 * - Names it PREFIX, the given name and 12 random hex digits.
	 * - Drops it also after an uncaught exception.
	 *
	 * @param  string  $name  The package and the suite, such as cms_browser: lowercase letters, digits and underscores, at most 38.
	 * @return static
	 * @throws \InvalidArgumentException  When the name has other characters or is longer.
	 * @throws \RuntimeException  When the server is down or refuses the user.
	 */
	public static function create(string $name): static {
		// The server allows 64 characters.
		if (\preg_match('/^[a-z0-9_]{1,38}$/D', $name) !== 1) {
			throw new \InvalidArgumentException("Invalid name for a test database: '{$name}'");
		}

		$connection = self::connect();
		$name = self::PREFIX . $name . '_' . \bin2hex(\random_bytes(6));
		$connection->query('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
		$database = new static($connection, $name);
		\register_shutdown_function($database->drop(...));
		$connection->select_db($name);

		return $database;
	}


	/**
	 * Open another connection to the server, for a second session or a process of the suite.
	 *
	 * @param  string  $database  Database to select, or '' for none.
	 * @return \mysqli  Connection with the utf8mb4 charset, whose errors throw.
	 * @throws \RuntimeException  When the server is down or refuses the user, or the database is not there.
	 */
	public static function connect(string $database = ''): \mysqli {
		\mysqli_report(\MYSQLI_REPORT_ERROR | \MYSQLI_REPORT_STRICT);

		try {
			// getenv() returns false when the variable is unset; the cast makes that no password.
			$connection = new \mysqli(self::HOST, self::USER, (string)\getenv('CITOMNI_TEST_PASSWORD'), $database, self::PORT);
		} catch (\mysqli_sql_exception $e) {
			throw new \RuntimeException('Cannot connect to the test server as ' . self::USER . '@' . self::HOST . ':' . self::PORT . ': ' . $e->getMessage() . '. The README of citomni/testing says how to create the user; the password comes from CITOMNI_TEST_PASSWORD.', 0, $e);
		}

		$connection->set_charset('utf8mb4');

		return $connection;
	}


	/**
	 * Run an SQL script with one or more statements, and discard what it returns.
	 *
	 * @param  string  $sql  Script, such as the content of a schema file.
	 * @return void
	 */
	public function import(string $sql): void {
		$this->connection->multi_query($sql);

		do {
			$result = $this->connection->store_result();

			if ($result instanceof \mysqli_result) {
				$result->free();
			}
		} while ($this->connection->more_results() && $this->connection->next_result());
	}


	/**
	 * Return the cfg with which the db service of citomni/infrastructure uses the database.
	 *
	 * Notes:
	 * - The password is not part of it: The service reads it from the secrets of the app.
	 *
	 * @return array{db:array{host:string,port:int,user:string,name:string,charset:string}}
	 */
	public function cfg(): array {
		return ['db' => ['host' => self::HOST, 'port' => self::PORT, 'user' => self::USER, 'name' => $this->name, 'charset' => 'utf8mb4']];
	}


	/**
	 * Drop the database. Safe to call more than once.
	 *
	 * @return void
	 * @throws \RuntimeException  When a transaction that the suite has left open still holds a table after 5 seconds.
	 */
	public function drop(): void {
		if ($this->dropped) {
			return;
		}

		// A connection of its own works whatever the suite has done to the other one. The server's
		// own limit for the locks of other sessions can be a day.
		$connection = self::connect();
		$connection->query('SET SESSION lock_wait_timeout = 5');

		try {
			$connection->query('DROP DATABASE `' . $this->name . '`');
		} catch (\mysqli_sql_exception $e) {
			throw new \RuntimeException('Cannot drop ' . $this->name . ', which a transaction may still use: ' . $e->getMessage(), 0, $e);
		}

		$this->dropped = true;
	}


}
