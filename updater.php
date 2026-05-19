<?php
$databaseHost = 'localhost';
$databaseUser = 'wawan';
$databasePassword = 'Pass123';
$databaseName = 'app';

$redis = new Redis();
$redis->connect('127.0.0.1', 6379);

$mysqli = new mysqli($databaseHost, $databaseUser, $databasePassword, $databaseName);

if ($mysqli->connect_error) {
    die("MySQL connection failed: " . $mysqli->connect_error);
}

$realTimeCheckInterval = 15;

while (true) {
    $currentTimestamp = time();
    $currentHourMinute = date('H:i');
	$hourMinute = strtotime($currentHourMinute);
	$currentTimeYmdHiString = date('Y-m-d H:i:s');
	$currentDateTime = strtotime(date('Y-m-d H:i'));
	$currentDate = strtotime(date('Y-m-d'));

    $query = "SELECT * FROM rem_data WHERE status = 'running' AND notification_status != 'completed'";
    $result = $mysqli->query($query);

    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
			$lastNotifiedDate = strtotime($row['last_notified_date']);
			$hourMinuteSnoozeTime = date('Y-m-d H:i', strtotime($row['snooze_time']));
			$snoozeTime = strtotime($row['snooze_time']);
            $reminderTimeString = getReminderTime($row);
			$reminderTime = strtotime($reminderTimeString);
			$reminderTimes = getReminderTimes($row);
			$whatsappNumber = getWhatsAppNumbers($row);
			
			// Customize the date format based on recurring type
			$dateFormat = 'Y-m-d H:i';
			$recurringDueDate = 'Y-m-d H:i';

			if (strpos($row['recurring_type'], 'every_month_n') !== false) {
				$dateFormat = 'F j H:i';
				$recurringDueDate = 'F j H:i';
			} elseif ($row['recurring_type'] === 'every_week_n') {
				$dateFormat = 'l H:i';
				$recurringDueDate = 'l H:i';
			} elseif ($row['recurring_type'] === 'every_day_n') {
				$dateFormat = 'j H:i';
				$recurringDueDate = 'j H:i';
			} elseif ($row['recurring_type'] === 'every_hour_n') {
				$dateFormat = 'H:i';
				$recurringDueDate = 'H:i';
			}
			
			if ($row['category'] === 'once') {
				$dueDate = $reminderTimeString;
				$dueDateType = $reminderTimeString;
			} elseif ($row['category'] === 'recurring') {
				$dueDate = $reminderTimeString;
				$dueDateType = $reminderTimeString;
			}

			$snoozeIsNotZero = snoozeIsNotZero($row);
			$upperTitle = strtoupper($row['title']);
			$italicizedDescription = italicizedWhatsapp($row['description']);

$message = "⏰ *{$upperTitle}*
						
$italicizedDescription

_🕝 Reminder Time: *{$dueDateType}*_{$snoozeIsNotZero}

_✒️ Author: *{$row['user']}*_
_🆔 No: *{$row['id']}*_

_🌐 http://192.168.0.195/app/reminder_\n";

				//var_dump($dueDate); var_dump($row['id']);
				//var_dump($row['upcoming_reminder'] === null || strtotime($row['upcoming_reminder']) < $currentTimestamp || strtotime($row['upcoming_reminder']) > $snoozeTime || $row['notification_status'] === 'reminded' || $row['notification_status'] === 'snoozed');
				//echo "\n";
				
				if ($row['upcoming_reminder'] === null || (strtotime($row['upcoming_reminder']) + 17) < $currentTimestamp) { // || strtotime($row['upcoming_reminder']) > $snoozeTime
					// Update Next Reminder in the database
					$setUpcomingReminder = "UPDATE rem_data SET upcoming_reminder='{$dueDate}' WHERE id={$row['id']}";
					$mysqli->query($setUpcomingReminder);
				}
				if (($row['snooze_time'] === null || $snoozeTime < $reminderTime) &&
					($row['notification_status'] !== 'snoozing' && $row['notification_status'] !== 'reminding')) { // $row['notification_status'] !== 'pending' // $snoozeTime < $currentTimestamp ||
					$snoozeInterval = $row['snooze_interval']; // In minutes
					$fixSnoozeTime = (new DateTimeImmutable($reminderTimeString))->modify('+' . $snoozeInterval . ' minutes')->format("Y-m-d H:i");
					// Update snooze time in the database
					$updateQuery = "UPDATE rem_data SET snooze_time='$fixSnoozeTime' WHERE id={$row['id']}";
					$mysqli->query($updateQuery);
				}
					if ($row['notification_status'] === 'pending') {
						if ($row['category'] === 'once') {
								if ($currentTimestamp >= $reminderTime && $currentTimestamp < ($reminderTime + 30) && $snoozeTime > $reminderTime) {
									sendReminder($message, $row, $whatsappNumber);
									echo "$currentTimeYmdHiString - Once: sendReminder: notification_status: {$row['notification_status']}, snooze_count={$row['snooze_count']}, snooze_time={$row['snooze_time']}\n\n";
								}
						} elseif ($row['category'] === 'recurring') {
								if ($currentTimestamp >= $reminderTime && $currentTimestamp < ($reminderTime + 30) && $snoozeTime > $reminderTime) {
									sendReminder($message, $row, $whatsappNumber);
									echo "$currentTimeYmdHiString - Recurring: sendReminder: notification_status: {$row['notification_status']}, snooze_count={$row['snooze_count']}, snooze_time={$row['snooze_time']}\n\n";
								}
						}
					}
				if ($row['snooze_count'] > 1) {
					// Check if snooze time is set
						if ($row['notification_status'] != 'snoozed' && $row['snooze_time'] !== null && ($hourMinute === $snoozeTime)) { // && $snoozeTime > $reminderTime
							sendSnoozeReminder($message, $row, $whatsappNumber);
							echo "$currentTimeYmdHiString - sendSnoozeReminder... notification_status: {$row['notification_status']}, snooze_count={$row['snooze_count']}, snooze_time={$row['snooze_time']}\n\n";
							// Calculate snooze time for the next reminder
							$snoozeInterval = $row['snooze_interval']; // In minutes
							$nextSnoozeTime = strtotime("+$snoozeInterval minutes", strtotime($row['snooze_time']));
							// Update snooze time in the database
							$updateQuery = "UPDATE rem_data SET notification_status='snoozing', last_notified_date=NOW(), snooze_time = '" . date('Y-m-d H:i', $nextSnoozeTime) . "' WHERE id={$row['id']}";
							$mysqli->query($updateQuery);
						}
				} elseif ($row['snooze_count'] == 1) {
						if ($row['notification_status'] != 'snoozed' && $row['snooze_time'] !== null && ($hourMinute === $snoozeTime)) { // && $snoozeTime > $reminderTime
							sendSnoozeReminder($message, $row, $whatsappNumber);
							echo "$currentTimeYmdHiString - sendSnoozeReminder... notification_status: {$row['notification_status']}, snooze_count==1 = {$row['snooze_count']}, snooze_time={$row['snooze_time']}\n\n";
							// Calculate snooze time for the next reminder
							$snoozeInterval = $row['snooze_interval']; // In minutes
							$nextSnoozeTime = strtotime("+$snoozeInterval minutes", strtotime($row['snooze_time']));
							// Update snooze time in the database
							$updateQuery = "UPDATE rem_data SET notification_status='snoozing', last_notified_date=NOW(), snooze_time=NOW() WHERE id={$row['id']}"; //, snooze_time = '" . date('Y-m-d H:i', $nextSnoozeTime) . "'
							$mysqli->query($updateQuery);
						}
				} else { // snooze_count == 0
					if ($row['snooze_time'] !== null && ($row['notification_status'] === 'reminding' || $row['notification_status'] === 'snoozing')) { // && $snoozeTime <= $currentTimestamp, strtotime($row['upcoming_reminder']) < strtotime($row['last_notified_date'])
						// Check if all snooze reminders are sent and mark the reminder as completed
						if ($row['category'] === 'once') {
							$updateQuery = "UPDATE rem_data SET notification_status='completed', last_notified_date=NOW() WHERE id={$row['id']}";
							$mysqli->query($updateQuery);
						} elseif ($row['category'] === 'recurring') {
								$snoozeInterval = $row['snooze_interval']; // In minutes
								if ($row['recurring_type'] === 'every_month_n') {
									// Calculate snooze time for the next reminder
									$nextSnoozeTime = strtotime("+$snoozeInterval minutes +1 year", $reminderTime);
								} elseif ($row['recurring_type'] === 'every_week_n') {
									// Calculate snooze time for the next reminder
									$nextSnoozeTime = strtotime("+$snoozeInterval minutes +1 week", $reminderTime);
								} elseif ($row['recurring_type'] === 'every_day_n') {
									// Calculate snooze time for the next reminder
									$nextSnoozeTime = strtotime("+$snoozeInterval minutes +1 day", $reminderTime);
								} else {
									// Calculate snooze time for the next reminder
									$nextSnoozeTime = strtotime("+$snoozeInterval minutes +1 day", $reminderTime);
								}
								if ($row['original_snooze_count'] > 0) {
									$updateQuery = "UPDATE rem_data SET notification_status='snoozed', last_notified_date=NOW() WHERE id={$row['id']}"; //, snooze_time = '" . date('Y-m-d H:i', $nextSnoozeTime) . "'
									$mysqli->query($updateQuery);
								} else {
									$updateQuery = "UPDATE rem_data SET notification_status='reminded', last_notified_date=NOW() WHERE id={$row['id']}"; //, snooze_time = '" . date('Y-m-d H:i', $nextSnoozeTime) . "'
									$mysqli->query($updateQuery);
								}
								$updateQuery1 = "UPDATE rem_data SET snooze_count={$row['original_snooze_count']}, upcoming_reminder='{$dueDate}', notification_status='pending' WHERE id={$row['id']}";
								$mysqli->query($updateQuery1);
						}
					}
				}
		}
		sleep($realTimeCheckInterval);
    } else {
		echo "No reminder!\n";
		sleep($realTimeCheckInterval);
    }
}

$mysqli->close();

function getFormattedSnoozeTime($row, $reminderTime) {
	// Customize the date format based on recurring type
	$snoozeTimeFormat = 'Y-m-d H:i';
	if (strpos($row['recurring_type'], 'every_month_n') !== false) {
		$snoozeTimeFormat = 'j F';
	} elseif ($row['recurring_type'] === 'every_week_n') {
		$snoozeTimeFormat = 'l H:i';
	} elseif ($row['recurring_type'] === 'every_day_n') {
		$snoozeTimeFormat = 'j H:i';
	} elseif ($row['recurring_type'] === 'every_hour_n') {
		$snoozeTimeFormat = 'H:i';
	}
    return date($snoozeTimeFormat, $reminderTime);
}

function sendReminder($message, $row, $whatsappNumber) {
    global $redis, $mysqli;
    // Add the reminder task to the Redis queue
    $reminderData = array(
        'whatsapp_group_id' => getWhatsAppGroupID($row['whatsapp_group']),
		'message' => $message,
		'mentions' => $whatsappNumber
    );
    $redis->lpush('reminder_queue', json_encode($reminderData));
    // Echo the message for testing
    echo $message . "\n";
	// If the reminder sent, mark it as reminding
	$updateQuery = "UPDATE rem_data SET notification_status='reminding', last_notified_date=NOW() WHERE id={$row['id']}";
	$mysqli->query($updateQuery);
	// Call the sendWhatsAppMessage function
    sendWhatsAppMessage($reminderData['whatsapp_group_id'], $message, $whatsappNumber);
}

function sendSnoozeReminder($message, $row, $whatsappNumber) {
    global $snoozeTime, $redis, $mysqli;

    // Send snooze reminder to Redis queue
    $snoozeData = array(
        'whatsapp_group_id' => getWhatsAppGroupID($row['whatsapp_group']),
		'message' => $message,
		'mentions' => $whatsappNumber
    );
    $redis->lpush('reminder_queue', json_encode($snoozeData));
    // Echo the snooze reminder for testing
    echo $message . "\n";
    // Update snooze count and time in the database
    $updateQuery = "UPDATE rem_data SET snooze_count = snooze_count - 1 WHERE id={$row['id']}"; //snooze_time = '" . date('Y-m-d H:i', $snoozeTime) . "'
    $mysqli->query($updateQuery);
	// Call the sendWhatsAppMessage function
    sendWhatsAppMessage($snoozeData['whatsapp_group_id'], $message, $whatsappNumber);
}

function getReminderTime($row) {
    // Get the current day, month, and time
    $currentDay = date('l'); // Full textual representation of the day
    $currentMonth = date('F'); // Full textual representation of the month
    $currentDate = date('j'); // Day of the month
    $currentHour = date('H:i'); // 24-hour format
    // Extract values from the $row array
    $category = $row['category'];
	$recurringType = $row['recurring_type'];
    $notificationMonth = $row['notification_month'];
    $notificationDayOfWeek = $row['notification_day_of_week'];
    $notificationDayOfMonth = $row['notification_day_of_month'];
    $notificationTime = $row['notification_time'];	
	$reminderDateTime = (new DateTime($row['notification_datetime']))->format('Y-m-d H:i');
	
    if ($category === 'recurring') {
		// Determine the recurring type
		if ($recurringType === 'every_month_n') {
            // NEW FIXED LOGIC FOR every_month_n
            $months = explode(',', $notificationMonth);
            $currentTimestamp = time();
            $candidates = [];
            
            // Generate all possible dates for this year and next year
            $currentYear = (int)date('Y');
            for ($yearOffset = 0; $yearOffset <= 1; $yearOffset++) {
                $testYear = $currentYear + $yearOffset;
                foreach ($months as $month) {
                    $monthTrimmed = trim($month);
                    $testDateString = "$monthTrimmed $notificationDayOfMonth, $testYear $notificationTime";
                    $testTimestamp = strtotime($testDateString);
                    
                    // Only consider future dates (with 2 minute buffer)
                    if ($testTimestamp && ($testTimestamp + 120) > $currentTimestamp) {
                        $candidates[] = $testTimestamp;
                    }
                }
            }
            
            // Sort and get the earliest future date
            if (!empty($candidates)) {
                sort($candidates);
                $reminderDateTime = date('Y-m-d H:i', $candidates[0]);
            } else {
                // Fallback: use first month of next year
                $monthTrimmed = trim($months[0]);
                $reminderDateTimeString = "$monthTrimmed $notificationDayOfMonth, " . ($currentYear + 1) . " $notificationTime";
                $reminderDateTime = date('Y-m-d H:i', strtotime($reminderDateTimeString));
            }
            
            // Return early to avoid the problematic code at line 315
            return $reminderDateTime;
            
        } elseif ($recurringType === 'every_week_n') {
			// Explode the specified days of the week
			$daysOfWeek = explode(',', $notificationDayOfWeek);
			// Construct $reminderTime array based on the current day
			$currentDayIndex = array_search($currentDay, $daysOfWeek);
			$reminderTime = array_merge(
				array_slice($daysOfWeek, $currentDayIndex),
				array_slice($daysOfWeek, 0, $currentDayIndex)
			);
			// Find the closest reminder time based on the current time
			foreach ($reminderTime as $day) {
				$reminderDateTimeString = $day . ' ' . $notificationTime;
				// Check if the constructed reminder time is in the future
				$reminderDateTime = new DateTime($reminderDateTimeString);
				if ($reminderDateTime > new DateTime()) {
					break;
				}
			}
		} elseif ($recurringType === 'every_day_n') {
			// For every_day_n, consider every day of the current month
			$reminderTime = [$notificationDayOfMonth];
			$reminderDateTimeString = "$currentMonth $notificationDayOfMonth $notificationTime";
		} elseif ($recurringType === 'every_hour_n') {
			$reminderTime = [$notificationTime];
			// Find the closest reminder time based on the current time
			foreach ($reminderTime as $hour) {
				$reminderDateTimeString = $hour;
				// Check if the constructed reminder time is in the future
				$reminderDateTime = new DateTime($reminderDateTimeString);
				if ($reminderDateTime > new DateTime()) {
					break;
				}
			}
		} else {
			// Handle other recurring types if needed
			return "Unsupported recurring type.";
		}

		// Create an array with the remaining days or months, starting from the current day or month
		$remainingTime = array_merge(array_slice($reminderTime, array_search($currentHour, $reminderTime)), $reminderTime);

		// Find the closest reminder time
		foreach ($remainingTime as $time) {
			$reminderDateTimeString = '';
			if ($recurringType === 'every_month_n') {
				$preReminderDateTimeString = "$time $notificationDayOfMonth $notificationTime";
				if ((new DateTime($time))->format('n') < (new DateTime($currentMonth))->format('n') &&
				(strtotime($row['snooze_time']) + 60) < time() && strtotime($preReminderDateTimeString) < time() &&
					($row['notification_status'] === 'snoozed' || $row['notification_status'] === 'reminded' || $row['notification_status'] === 'pending')) {
				$reminderDateTimeString = (new DateTime($preReminderDateTimeString))->modify('next year')->format('Y-m-d H:i');
				} else {
					$reminderDateTimeString = "$time $notificationDayOfMonth $notificationTime";
				}
			} elseif ($recurringType === 'every_week_n') {
				$reminderDateTimeString = $time . ' ' . $notificationTime;
			} elseif ($recurringType === 'every_day_n') {
				$currentMonthReminderString = "$currentMonth $time $notificationTime";
				$currentMonthReminderTime = strtotime($currentMonthReminderString);
				// Only advance to next month if current month's date has already passed
				if ((strtotime($row['snooze_time']) + 60) < time() && $currentMonthReminderTime < time() &&
					($row['notification_status'] === 'snoozed' || $row['notification_status'] === 'reminded' || $row['notification_status'] === 'pending')) {
					$reminderDateTimeString = (new DateTime($currentMonthReminderString))->modify('+1 month')->format('Y-m-d H:i');
				} else {
					$reminderDateTimeString = $currentMonthReminderString;
				}
			} elseif ($recurringType === 'every_hour_n') {
				if ((strtotime($row['snooze_time']) + 60) < time() && strtotime($time) < time() &&
				($row['notification_status'] === 'snoozed' || $row['notification_status'] === 'reminded' || $row['notification_status'] === 'pending')) {
					$reminderDateTimeString = (new DateTime($time))->modify('+1 day')->format('Y-m-d H:i');
				} else {
					$reminderDateTimeString = $time;
				}
			}
			if ($reminderDateTimeString) {
				$reminderDateTime = date('Y-m-d H:i', strtotime($reminderDateTimeString));
				if (strtotime("$reminderDateTime +2 minutes") > time()) {
					break;
				}
			}
		}
	}
    return $reminderDateTime;
}

function getReminderTimes($row) {
    $reminderTimes = "{$row['notification_datetime']}";
	$nt = "{$row['notification_time']}";
	$noSecondNt = date("H:i", strtotime($nt));

    if ($row['category'] === 'recurring') {
        if (strpos($row['recurring_type'], 'every_month_n') !== false) {
			$reminderTimes = "{$row['notification_month']} {$row['notification_day_of_month']} $noSecondNt";
        } elseif ($row['recurring_type'] === 'every_week_n') {
			$reminderTimes = "{$row['notification_day_of_week']} $noSecondNt";
        } elseif ($row['recurring_type'] === 'every_day_n') {
            $reminderTimes = "{$row['notification_day_of_month']} $noSecondNt";
        } elseif ($row['recurring_type'] === 'every_hour_n') {
			$reminderTimes = "$noSecondNt";
        }
    }

    return $reminderTimes;
}

function snoozeIsNotZero($row) {
	global $hourMinute, $hourMinuteSnoozeTime, $reminderTime, $snoozeTime;
	$originalSnoozeCount = $row['original_snooze_count'];
	$snoozeCount = $row['snooze_count'];
	$currentSnoozeCount = $row['snooze_count'] - 1;
	$snoozeInterval = $row['snooze_interval'];
	$currentSnoozeTime = date('Y-m-d H:i', strtotime("+$snoozeInterval minutes", strtotime($hourMinuteSnoozeTime)));
	$notificationStatus = $row['notification_status'];
	$snoozeInfo = "";
	if ($hourMinute === $reminderTime || $hourMinute === $snoozeTime) { //
		if ($snoozeCount > 1) {
			if ($notificationStatus == 'pending' || $notificationStatus == 'snoozed') {
				$snoozeInfo = "\n_🔄 Snoozes: *{$snoozeCount}/{$originalSnoozeCount}*_\n_⏳ Next Reminder: *{$hourMinuteSnoozeTime}*_";
			} else {
				$snoozeInfo = "\n_🔄 Snoozes: *{$currentSnoozeCount}/{$originalSnoozeCount}*_\n_⏳ Next Reminder: *{$currentSnoozeTime}*_";
			}
		} elseif ($row['snooze_count'] == 1) {
			if ($notificationStatus == 'pending' || $notificationStatus == 'snoozed') {
				$snoozeInfo = "\n_🔄 Snoozes: *{$snoozeCount}/{$originalSnoozeCount}*_\n_⏳ Next Reminder: *{$hourMinuteSnoozeTime}*_";
			} else {
				$snoozeInfo = "\n_⚠ *LAST REMINDER❗*_";
			}
		} else {
			$snoozeInfo = "\n_⚠ *LAST REMINDER❗*_";
		}
	}
	return $snoozeInfo;
}

function getWhatsAppGroupID($whatsappGroupName) {
    global $mysqli;
    // Sanitize the input to prevent SQL injection
    $whatsappGroupName = $mysqli->real_escape_string($whatsappGroupName);
    // Query to retrieve the WhatsApp Group ID based on the provided group name
    $query = "SELECT unique_id FROM rem_whatsapp WHERE name = '$whatsappGroupName'";
    $result = $mysqli->query($query);

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        return $row['unique_id'];
    }
    // Return null if no matching group name is found
    return null;
}

function sendWhatsAppMessage($whatsapp_group_id, $message, $whatsappNumber) {
    $data = array(
        'groupId' => $whatsapp_group_id,
        'text' => $message,
		'mentions' => $whatsappNumber
    );
    $url = 'http://192.168.0.195:8099/send-group';
    $json_data = json_encode($data);
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $json_data);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Content-Type: application/json',
        'x-api-key: JSM123'
    ));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        echo 'Error:' . curl_error($ch);
    }
    curl_close($ch);
}

function italicizedWhatsapp($text) {
    // Separate lines and add "_" at the beginning and end of each visible text
    $lines = explode("\n", $text);
    $wrappedLines = array_map(function($line) {
        $trimmedLine = trim($line);
        return $trimmedLine !== '' ? '_' . $trimmedLine . '_' : $line;
    }, $lines);

    // Combine the lines back into a single string
    $wrappedText = implode("\n", $wrappedLines);

    return $wrappedText;
}

function getWhatsAppNumbers($row) {
    global $mysqli;
    $waNumbers = array();
	$queryCondition = "WHERE is_active = '1'" .
		(($row['mentions'] === 'author') ? " AND name='{$row['user']}'" : "");
	$query = "SELECT whatsapp FROM rem_members {$queryCondition}";
    $result = $mysqli->query($query);
    if ($result) {
        while ($resultRow = $result->fetch_assoc()) {
            $waNumber = $resultRow['whatsapp'];
            // Convert to WhatsApp format
            $convertedNumbers = convertToInternationalNumbers($waNumber);
            $waNumbers = array_merge($waNumbers, $convertedNumbers);
        }
        // Return null if no matching WhatsApp Numbers are found
        return ($waNumbers) ? $waNumbers : null;
    }
    // Return null if there's an error
    return null;
}

function convertToInternationalNumbers($phoneNumbers) {
    if (!is_array($phoneNumbers)) {
        // If it's a single value, convert it to an array for consistency
        $phoneNumbers = array($phoneNumbers);
    }
    $internationalNumbers = array();
    foreach ($phoneNumbers as $phoneNumber) {
        // Remove leading '0'
        $numericPhoneNumber = ltrim($phoneNumber, '0');
        // Add the country code '62' if it's not already present
        if (substr($numericPhoneNumber, 0, 2) !== '62') {
            $numericPhoneNumber = '62' . $numericPhoneNumber;
        }
        $internationalNumbers[] = $numericPhoneNumber;
    }
    return $internationalNumbers;
}
