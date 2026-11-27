<?php
/**
 * Page Setup items
 *     MUST be at the top of this page!
 */
$page_title = "ItemDB Recipe Search";
$body_class = "aoc";

require_once "init.php";

$search = urldecode(request_var("search", ""));
$pre = request_var("pre", "");

$botname = request_var("botname", "");
$checksum = urldecode(request_var("checksum", ""));

$passkey = "**INVALID**";
$new_checksum = "**NOTHING**";

if ($botname != "")
{
	$sql = "SELECT Passkey FROM itemdb_bots WHERE BotName = ?";
	$result = $mm_db->sql_query_parms($sql, array($botname));
	if(count($result) > 0) { $passkey = $result[0]->Passkey; }

	$salt = $passkey . "_" . $botname;
	$new_checksum = md5('aocrecipe' . $salt );
}

if ($search != "" && $pre != "" && $botname != "" && $checksum == $new_checksum)
{
	if (is_numeric($search))
	{
		//Search by ID
		$sql = 'SELECT 	DISTINCT a.Qty, b.ItemName, b.LowID, b.HighID, b.Color
				FROM 	itemdb_recipes a
						JOIN itemdb_items b ON b.LowID = a.LowID AND b.HighID = a.HighID
				WHERE 	b.HighID = ? AND ItemName NOT LIKE "%??%"
				ORDER 	BY b.ItemName';
		$result_recipe = $mm_db->sql_query_parms($sql, array($search));

		if(count($result_recipe) > 0)
		{
			$output = FormatSingleRecipie($result_recipe, $mm_db, $botname);
		}
		else 
		{
			$output = "Item Search: No Rows Found for the supplied Item ID";
		}
	}
	else 
	{
		//Search By Text
		$where = $search == "***all***" ? "" : "WHERE b.ItemName LIKE ?";
		$sql = 'SELECT 	DISTINCT a.Qty, b.ItemName, b.LowID, b.HighID, b.Color
				FROM 	itemdb_recipes a
						JOIN itemdb_items b ON b.LowID = a.LowID AND b.HighID = a.HighID
						JOIN (
							SELECT b.HighID, MIN(b.ItemName) ItemName
							FROM itemdb_recipes a
								JOIN itemdb_items b ON b.LowID = a.LowID AND b.HighID = a.HighID
							' . $where . '
							GROUP BY b.HighID
							ORDER BY ItemName, b.HighID
							LIMIT 30
						) matches ON matches.HighID = b.HighID AND matches.ItemName = b.ItemName
				ORDER BY b.ItemName, b.HighID, b.LowID, b.Color, a.Qty';
		if ($search == "***all***")
		{
			$result_recipe = $mm_db->sql_query($sql);
		}
		else
		{
			$result_recipe = $mm_db->sql_query_parms($sql, array("%" . $search . "%"));
		}
		$result_recipe = UniqueItemsByHighID($result_recipe);

		if(count($result_recipe) == 1)
		{
			$output = FormatSingleRecipie($result_recipe, $mm_db, $botname);
		}
		elseif(count($result_recipe) > 1)
		{
			$output = "<a href=\"text://<center><font color='#6d6dff' face='hyborianlarge'><b>Recipe Item Search Results<br />using the parameters '" . $search . "'</b></font><br /><font color='#6d6dff' face='normal'>from the MeatHooks Minions Central Items Database</font></center><br /><br />";

			for($r=0; $r<count($result_recipe); $r++) 
			{
				$recipe = $result_recipe[$r];

				$output .= "<font color='#000000'>__</font><font color='#ff9900'>Recipe </font>";
				$output .= "<a style='text-decoration:none' href='chatcmd:///tell " . $botname . " itemrecipes " . $recipe->HighID . "'><font color=#" . $recipe->Color . ">[" . $recipe->ItemName . "]</font> <font color='#ff9900'>(makes " . $recipe->Qty . " per)</font></a><br /><br />";
			}

			$output .= "<br /><br /><br /><font color='#c0c0c0'>Results are limited to 30 recipe items.</font>";

			$output .= "\" style=text-decoration:none><font color='#FF8000'>[Recipe Item Search Results using the parameters '" . $search . "']</font></a>";
		}
		else 
		{
			$output = "Item Search: No Rows Found for the supplied search word(s)";
		}
	}
}
else 
{
	$output = "Item Search: Error with parameters or checksum";
}

echo $output;

function FormatSingleRecipie($result_recipe, $mm_db, $botname)
{
	$output = "<a href=\"text://<center><font color='#6d6dff' face='hyborianlarge'><b>Recipe Item Search Results</b></font><br /><font color='#6d6dff' face='normal'>from the MeatHooks Minions Central Items Database</font></center><br /><br />";

	$sql = 'SELECT 	DISTINCT a.Qty RecipeQty, a.Item_Qty Qty, a.InsertOn, b.ItemName, b.LowID, b.HighID, b.Color,
					CASE WHEN EXISTS (SELECT 1 FROM itemdb_recipes c WHERE c.LowID = a.Item_LowID AND c.HighID = a.Item_HighID) THEN "Y" ELSE "N" END IsRecipe,
					CASE WHEN EXISTS (SELECT 1 FROM itemdb_recipes c WHERE c.LowID = a.Item_LowID AND c.HighID = a.Item_HighID AND c.Item_LowID = a.LowID AND c.Item_HighID = a.HighID) THEN "Y" ELSE "N" END IsReciprocal
			FROM 	itemdb_recipes a
					JOIN itemdb_items b ON b.LowID = a.Item_LowID AND b.HighID = a.Item_HighID
			WHERE 	a.LowID = ? AND a.HighID = ? AND b.ItemName NOT LIKE "%??%"
			ORDER 	BY b.ItemName, b.LowID, b.HighID';
	$result = $mm_db->sql_query_parms($sql, array($result_recipe[0]->LowID, $result_recipe[0]->HighID));
	$recipes = GroupRecipeIngredients($result);
	if (count($recipes) == 0)
	{
		$recipes[] = array('qty' => $result_recipe[0]->Qty, 'items' => array(), 'shared' => array(), 'label' => '');
	}

	if (count($recipes) > 1)
	{
		$output .= "<font color='#c0c0c0'>Recipe groupings are approximate; ingredient quantities may vary.</font><br /><br />";
	}
	$output .= "<br /><font face='large' color='#ff9900'>Recipe </font>";
	$output .= "<a style='text-decoration:none' href='chatcmd:///tell " . $botname . " items " . $result_recipe[0]->HighID . "'><font face='large' color=#" . $result_recipe[0]->Color . ">[" . $result_recipe[0]->ItemName . "]</font>";
	if (count($recipes) == 1)
	{
		$output .= " <font face='large' color='#ff9900'>(makes " . $recipes[0]['qty'] . " per)</font>";
	}
	$output .= "</a><br />";
	$output .= "<font face='large' color='#ff9900'>" . str_repeat("_", strlen($result_recipe[0]->ItemName) + 20) . "</font><br /><br />";

	$recipeNumber = 0;
	foreach ($recipes as $recipe)
	{
		$recipeNumber++;
		if (count($recipes) > 1)
		{
			$output .= "<font face='large' color='#ff9900'>--- Recipe #" . $recipeNumber . " (makes " . $recipe['qty'] . " per) ---</font><br /><br />";
		}
		if ($recipe['label'] != '')
		{
			$output .= "<font color='#c0c0c0'>" . $recipe['label'] . "</font><br /><br />";
		}

		foreach ($recipe['items'] as $item)
		{
			$output .= FormatRecipeIngredient($item, $botname, false);
		}
		foreach ($recipe['shared'] as $item)
		{
			$output .= FormatRecipeIngredient($item, $botname, true);
		}
	}

	$sql = "SELECT 	ToonName, GuildName
			FROM 	itemdb_recipe_crafters
			WHERE 	LowID = ? AND HighID = ?
			ORDER	BY 
					CASE WHEN GuildName = 'MeatHooks Minions' THEN '_MeatHooks Minions' ELSE GuildName END";
	$result_crafters = $mm_db->sql_query_parms($sql, array($result_recipe[0]->LowID, $result_recipe[0]->HighID));
	if(count($result_crafters) > 0)
	{
		$output .= "<br /><br /><br /><font face='large' color='#ff9900'>Craftable by:</font><br />";
		$output .= "<font face='large' color='#ff9900'>" . str_repeat("_", 20) . "</font><br /><br />";

		for($r=0; $r<count($result_crafters); $r++) 
		{
			$crafter = $result_crafters[$r];

			$output .= $crafter->ToonName . " of the guild " . $crafter->GuildName . "<br />";
		}
	}

	$output .= "\" style=text-decoration:none><font color='#FF8000'>[Recipe Item Search Results - " . $result_recipe[0]->ItemName . "]</font></a>";

	return $output;
}

function FormatRecipeIngredient($item, $botname, $possiblyShared)
{
	$qty = $possiblyShared ? '?' : $item->Qty;
	$output = "<font color='#000000'>" . str_repeat("_", max(0, 3 - strlen($qty))) . "</font><font color='#ff9900'>" . $qty . "x </font>";
	$command = $item->IsRecipe == "Y" ? "itemrecipes" : "items";
	$output .= "<a style='text-decoration:none' href='chatcmd:///tell " . $botname . " " . $command . " " . $item->HighID . "'><font color=#" . $item->Color . ">[" . $item->ItemName . "]</font></a>";
	if ($possiblyShared)
	{
		$output .= " <font color='#c0c0c0'>(possibly shared; recorded " . $item->Qty . "x, quantity unconfirmed)</font>";
	}
	return $output . "<br /><br />";
}

function GroupRecipeIngredients($items)
{
	$quantities = array();
	$seen = array();
	foreach ($items as $item)
	{
		$qtyKey = 'qty:' . $item->RecipeQty;
		$itemKey = $qtyKey . ':' . $item->LowID . ':' . $item->HighID;
		if (isset($seen[$itemKey]))
		{
			continue;
		}
		$seen[$itemKey] = true;
		if (!isset($quantities[$qtyKey]))
		{
			$quantities[$qtyKey] = array('qty' => $item->RecipeQty, 'items' => array());
		}
		$quantities[$qtyKey]['items'][] = $item;
	}

	$recipes = array();
	foreach ($quantities as $quantity)
	{
		$reciprocal = array();
		$remaining = array();
		foreach ($quantity['items'] as $item)
		{
			if ($item->IsReciprocal == 'Y')
			{
				$reciprocal[] = $item;
			}
			else
			{
				$remaining[] = $item;
			}
		}

		if (count($reciprocal) > 1)
		{
			foreach ($reciprocal as $item)
			{
				$recipes[] = array('qty' => $quantity['qty'], 'items' => array($item), 'shared' => $remaining, 'label' => 'Possible recipe variant (reciprocal ingredient).');
			}
			continue;
		}

		$remaining = $quantity['items'];
		$clusters = array();
		foreach ($remaining as $item)
		{
			$timestamp = $item->InsertOn === null ? false : strtotime($item->InsertOn);
			$clusterIndex = null;
			foreach ($clusters as $index => $cluster)
			{
				if (($timestamp === false && $cluster['time'] === false) ||
					($timestamp !== false && $cluster['time'] !== false && max($timestamp, $cluster['latest']) - min($timestamp, $cluster['time']) <= 3))
				{
					$clusterIndex = $index;
					break;
				}
			}
			if ($clusterIndex === null)
			{
				$clusterIndex = count($clusters);
				$clusters[] = array('time' => $timestamp, 'latest' => $timestamp, 'items' => array());
			}
			elseif ($timestamp !== false)
			{
				$clusters[$clusterIndex]['time'] = min($clusters[$clusterIndex]['time'], $timestamp);
				$clusters[$clusterIndex]['latest'] = max($clusters[$clusterIndex]['latest'], $timestamp);
			}
			$clusters[$clusterIndex]['items'][] = $item;
		}
		foreach ($clusters as $cluster)
		{
			$clusterLabel = '';
			if (count($remaining) > 1)
			{
				$clusterLabel = $cluster['time'] === false ? 'Ingredients with unknown submission times are grouped together.' : 'Grouped by submission time (approximate).';
			}
			$recipes[] = array('qty' => $quantity['qty'], 'items' => $cluster['items'], 'shared' => array(), 'label' => $clusterLabel);
		}
	}
	return $recipes;
}

function UniqueItemsByHighID($items)
{
	$unique = array();
	foreach ($items as $item)
	{
		if (!isset($unique[$item->HighID]))
		{
			$unique[$item->HighID] = $item;
		}
	}
	return array_values($unique);
}

?>
